<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\UploadedFile as SentFile;
use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\Tool;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCart\Extension\Rest\UploadedFile;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Platform\WordPress\Extensions\AddedRoute;
use OrillaCart\Platform\WordPress\Extensions\AddOnAnswers;
use OrillaCart\Platform\WordPress\Extensions\AddOnRoutes;
use OrillaCart\Platform\WordPress\Extensions\CallAddOnRoute;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Security\TransientRateLimiter;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use OrillaCart\Shared\Http\Output\FileResponder;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Output\RedirectResponder;
use OrillaCart\Shared\Http\RedirectTargets;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\PageCall;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ReadOnlyRequest;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Extension\ToolingAddOn;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

/** What an add-on's route may say, and what it may answer (design 84, PLAN 1312). */
final class AddOnRoutesTest extends TestCase
{
    private MemoryLogger $logger;
    private PageCall $page;

    protected function setUp(): void
    {
        $this->logger = new MemoryLogger();
        $this->page = new PageCall();
    }

    public function testARouteKnownAtRunTimeIsAnsweredByItsClosure(): void
    {
        $answer = $this->called(new Route('GET', '/bookings/days/{day}', Access::Anyone), static fn(Request $request): array => ['day' => $request->params['day']], params: ['day' => 'a%20b']);

        self::assertSame([200, '{"day":"a b"}'], [$answer->getStatusCode(), (string) $answer->getBody()]);
    }

    public function testTheShoppersPageIsThereOnlyWhileTheRouteItAskedAnswers(): void
    {
        $route = new Route('POST', '/bookings/ask', Access::Anyone);
        $open = fn(): array => [$this->page->isOpen()];

        self::assertSame('[true]', (string) $this->called($route, $open, fromPage: true)->getBody());
        self::assertSame('[false]', (string) $this->called($route, $open)->getBody());
        try {
            $this->called($route, static fn(): never => throw new Refused('No.'), fromPage: true);
            self::fail('It answered.');
        } catch (HttpException) {
            self::assertFalse($this->page->isOpen(), 'closed however it ends');
        }
    }

    public function testARouteIsClosedToKeysUnlessItOpens(): void
    {
        $routes = $this->registered(static function (Registry $registry): void {
            $registry->route(new Route('GET', '/bookings/closed', Access::ViewOrders), static fn(): array => []);
            $registry->route(new Route('POST', '/bookings/open', Access::Orders, keys: true), static fn(): array => []);
            $registry->route(new Route('POST', '/bookings/price', Access::Orders, keys: true, changes: false), static fn(): array => []);
        })->routes();

        self::assertSame([[false, false], [true, true], [true, false]], array_map(static fn(AddedRoute $route): array => [$route->definition->keys, $route->definition->changes], $routes));
    }

    public function testAPathMayBeTheAddOnsNameAloneHoldDotsAndMixNamesIntoAPart(): void
    {
        $routes = $this->registered(static function (Registry $registry): void {
            $registry->route(new Route('GET', '/bookings', Access::Anyone), static fn(): array => []);
            $registry->route(new Route('GET', '/bookings/feed.xml', Access::Anyone), static fn(): array => []);
            $registry->route(new Route('GET', '/bookings/{day}.{kind}', Access::Anyone), static fn(): array => []);
        })->routes();

        self::assertSame(['/addons/bookings', '/addons/bookings/feed.xml', '/addons/bookings/{day}.{kind}'], array_map(static fn(AddedRoute $route): string => $route->definition->path, $routes));
    }

    public function testARouteThatCountsItsCallersItselfStillKeepsRobotsOut(): void
    {
        $guards = [];
        foreach ([false, true] as $itself) {
            $guards[] = $this->registered(static fn(Registry $registry) => $registry->route(new Route('POST', '/bookings/ask', Access::Anyone, countsItself: $itself), static fn(): array => []))->routes()[0]->definition->guard;
        }

        self::assertSame([AddedRoute::GUARD, AddedRoute::GUARD_COUNTS_ITSELF], $guards);
        self::assertArrayHasKey(AddedRoute::GUARD, TransientRateLimiter::limits());
        self::assertArrayNotHasKey(AddedRoute::GUARD_COUNTS_ITSELF, TransientRateLimiter::limits());
    }

    /** Another machine has no page to take a nonce from, and no captcha to answer: it is only counted. */
    public function testAServersRouteAsksForNoNonceAndCountsItsCallers(): void
    {
        $limits = [];
        foreach ([new Route('POST', '/bookings/told', Access::Server), new Route('POST', '/bookings/told', Access::Server, limit: 5), new Route('POST', '/bookings/told', Access::Server, countsItself: true)] as $says) {
            $route = $this->registered(static fn(Registry $registry) => $registry->route($says, static fn(): array => []))->routes()[0];
            self::assertFalse($route->definition->needsNonce('POST'));
            self::assertNull($route->definition->guard);
            $limits[] = $route->limit;
        }
        self::assertSame([1200, 5, null], $limits);
    }

    public function testARefusalSaysItsStatusItsCodeAndMore(): void
    {
        $route = new Route('POST', '/bookings/ask', Access::Orders);
        foreach ([
            [new Refused('No room.'), [422, 'orillacart_addon_refused', 'No room.', []]],
            [new Refused('Wait.', 429, 'bookings_busy', ['retry_after' => 60]), [429, 'bookings_busy', 'Wait.', ['retry_after' => 60]]],
        ] as [$refused, $said]) {
            try {
                $this->called($route, static fn(): never => throw $refused);
                self::fail('It answered.');
            } catch (HttpException $e) {
                self::assertSame($said, [$e->status, $e->errorCode, $e->getMessage(), $e->details]);
            }
        }
    }

    public function testARedirectMayGoToAHostTheAddOnNamesOverHttpsOnly(): void
    {
        $route = new Route('GET', '/bookings/onward', Access::Anyone);
        $onward = fn(string $url): string => $this->called($route, static fn(): Answer => Answer::redirect($url, hosts: ['Pay.example.com']))->getHeaderLine('Location');

        self::assertSame('https://pay.example.com/7?a=b', $onward('https://pay.example.com/7?a=b'));
        foreach (['http://pay.example.com/', 'https://pay.example.com.evil.example/', 'https://evil.example\\@pay.example.com/', "https://pay.example.com/\n", 'https://evil.example/', 'javascript://pay.example.com/'] as $url) {
            try {
                $onward($url);
                self::fail("It sent the visitor on to {$url}.");
            } catch (\LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAToolMayTakeTheRoutesFileAndRunCode(): void
    {
        $routes = $this->registered(static function (Registry $registry): void {
            $registry->route(new Route('POST', '/bookings/import', Access::Orders), static fn(): null => null, new Tool('bookings_import', 'Import', 'Imports a file.', risk: AssistantTool::CODE, file: true));
        })->routes();
        $tool = $routes[0]->tool?->tool;

        self::assertNotNull($tool);
        self::assertTrue($tool->file);
        self::assertSame([AssistantTool::CODE, null], [$tool->risk, $tool->input]);
        self::assertNotSame([], $tool->inputSchema['properties']);
    }

    /** @return iterable<string, array{Route, ?Tool}> */
    public static function wrong(): iterable
    {
        yield 'a pattern of no part' => [new Route('GET', '/bookings/{id}', Access::Orders, patterns: ['day' => '\d+']), null];
        yield 'a pattern that closes the shop\'s group' => [new Route('GET', '/bookings/{id}', Access::Orders, patterns: ['id' => 'a)|(b']), null];
        yield 'a pattern that names a group' => [new Route('GET', '/bookings/{id}', Access::Orders, patterns: ['id' => '(?<id>a)']), null];
        yield 'a pattern with the shop\'s delimiter' => [new Route('GET', '/bookings/{id}', Access::Orders, patterns: ['id' => 'a@b']), null];
        yield 'a part with the name of the shop\'s own' => [new Route('GET', '/bookings/{_orillacart_via}', Access::Orders), null];
        yield 'a read that counts its callers itself' => [new Route('GET', '/bookings/days', Access::Anyone, countsItself: true), null];
        yield 'a staff route that counts its callers itself' => [new Route('POST', '/bookings/days', Access::Orders, countsItself: true), null];
        yield 'a path of two slashes' => [new Route('GET', '/bookings//days', Access::Orders), null];
        yield 'a read that takes a file' => [new Route('GET', '/bookings/days', Access::Orders), new Tool('bookings_days', 'Days', 'Lists the days.', file: true)];
        yield 'a tool of a visitor\'s route' => [new Route('GET', '/bookings/days', Access::Anyone), new Tool('bookings_days', 'Days', 'Lists the days.')];
        yield 'a tool without the add-on\'s name' => [new Route('GET', '/bookings/days', Access::Orders), new Tool('days', 'Days', 'Lists the days.')];
        yield 'a tool of an unknown risk' => [new Route('POST', '/bookings/days', Access::Orders), new Tool('bookings_days', 'Days', 'Adds a day.', risk: 'some')];
        yield 'a tool with a risk that asks for no yes' => [new Route('POST', '/bookings/days', Access::Orders), new Tool('bookings_days', 'Days', 'Adds a day.', risk: 'money', unasked: 'it is small')];
        yield 'a read with a risk' => [new Route('GET', '/bookings/days', Access::Orders), new Tool('bookings_days', 'Days', 'Lists the days.', risk: 'money')];
        yield 'a tool that leaves out a part of the path' => [new Route('GET', '/bookings/{id}', Access::Orders), new Tool('bookings_show', 'Show', 'Shows one.', ['type' => 'object', 'properties' => ['day' => ['type' => 'string']]])];
        yield 'a description by a method no class has' => [new Route('POST', '/bookings/days', Access::Orders), new Tool('bookings_days', 'Days', 'Adds a day.', describe: 'say')];
    }

    #[DataProvider('wrong')]
    public function testARouteSaidWronglyLeavesItsAddOnOut(Route $route, ?Tool $tool): void
    {
        $registry = $this->registered(static fn(Registry $registry) => $registry->route($route, static fn(): array => [], $tool));

        self::assertSame([], $registry->routes());
        self::assertCount(1, $this->logger->records);
    }

    public function testTheSamePathTwiceIsRefusedUnlessThePatternsTellThemApart(): void
    {
        $add = static fn(string $first, string $second): \Closure => static function (Registry $registry) use ($first, $second): void {
            $registry->route(new Route('GET', '/bookings/{id}', Access::Anyone, patterns: ['id' => $first]), static fn(): array => []);
            $registry->route(new Route('GET', '/bookings/{day}', Access::Anyone, patterns: ['day' => $second]), static fn(): array => []);
        };

        self::assertCount(2, $this->registered($add('\d+', '[a-z]+'))->routes());
        self::assertCount(0, $this->registered($add('\d+', '\d+'))->routes());
    }

    public function testAPatternHoldsForWhatTheAddOnIsGiven(): void
    {
        $route = new Route('GET', '/bookings/files/{path}', Access::Anyone, patterns: ['path' => '[^.]+']);

        $this->expectException(HttpException::class);
        $this->called($route, static fn(): array => [], params: ['path' => '%2E%2E']);
    }

    public function testAMethodSaysItsToolAndWhatACallWouldDo(): void
    {
        $routes = $this->registered(static fn(Registry $registry) => $registry->add(ToolingAddOn::class, static fn(): ToolingAddOn => new ToolingAddOn()))->routes();
        self::assertSame([], $this->logger->records);

        $tools = array_values(array_filter(array_map(static fn(AddedRoute $route) => $route->tool, $routes)));
        self::assertCount(2, $tools, 'a route is no tool unless it says so');
        $tool = $tools[0]->tool;
        self::assertSame(['test_shop_move', 'Test Shop', 'customers', 'body', ['id' => 'id'], false, Capability::ORDERS], [$tool->name, $tool->area, $tool->risk, $tool->input, $tool->placeholders, $tool->readOnly, $tool->capability]);
        self::assertNotNull($tools[0]->describe);
        self::assertSame('Moves booking 7 to Monday.', ($tools[0]->describe)(['id' => 7, 'day' => 'Monday']));
    }

    public function testAToolWithoutItsInputTakesThePathsParts(): void
    {
        $routes = $this->registered(static function (Registry $registry): void {
            $registry->route(new Route('DELETE', '/bookings/{id}', Access::Orders, patterns: ['id' => '\d+']), static fn(): null => null, new Tool('bookings_cancel', 'Cancel', 'Cancels one.'));
            $registry->route(new Route('POST', '/bookings/{id}/seen', Access::Orders), static fn(): null => null, new Tool('bookings_seen', 'Seen', 'Notes it was seen.', unasked: 'a note for the shop only'));
        })->routes();

        self::assertSame(['type' => 'object', 'properties' => ['id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['id'], 'additionalProperties' => false], $routes[0]->tool?->tool->inputSchema);
        self::assertNull($routes[0]->tool->tool->input);
        self::assertSame(['deleting', null], [$routes[0]->tool->tool->risk, $routes[1]->tool?->tool->risk]);
    }

    /** @return iterable<string, array{Answer, int, string, array<string, string>}> */
    public static function answers(): iterable
    {
        yield 'a status' => [Answer::json(['id' => 7], 201), 201, '{"id":7}', ['Content-Type' => 'application/json; charset=utf-8']];
        yield 'nothing' => [Answer::json(null, 204), 204, '', []];
        yield 'a text' => [Answer::text('<b>'), 200, '<b>', ['Content-Type' => 'text/plain; charset=utf-8', 'X-Content-Type-Options' => 'nosniff']];
        yield 'a file' => [Answer::file('a;b', 'días.csv'), 200, 'a;b', ['Content-Type' => 'text/csv; charset=utf-8', 'Content-Disposition' => 'attachment; filename="d_as.csv"; filename*=UTF-8\'\'d%C3%ADas.csv', 'X-Content-Type-Options' => 'nosniff']];
        yield 'a page as a file' => [Answer::file('<script>', 'page.html'), 200, '<script>', ['Content-Type' => 'application/octet-stream']];
        yield 'a header' => [Answer::json([])->withHeader('ETag', '"7"')->withHeader('X-Addon-Total', '3')->withHeader('Cache-Control', 'max-age=60'), 200, '[]', ['ETag' => '"7"', 'X-Addon-Total' => '3', 'Cache-Control' => 'max-age=60']];
        yield 'a redirect' => [Answer::redirect('/booked/'), 303, '', ['Location' => '/booked/']];
    }

    /** @param array<string, string> $headers */
    #[DataProvider('answers')]
    public function testAnAnswerIsSentAsTheRouteSays(Answer $answer, int $status, string $body, array $headers): void
    {
        $sent = $this->called(new Route('GET', '/bookings/days', Access::Anyone), static fn(): Answer => $answer);

        self::assertSame([$status, $body], [$sent->getStatusCode(), (string) $sent->getBody()]);
        self::assertSame($headers, array_combine(array_keys($headers), array_map($sent->getHeaderLine(...), array_keys($headers))));
    }

    /** @return iterable<string, array{\Closure(): Answer}> */
    public static function refusedAnswers(): iterable
    {
        foreach (['Set-Cookie', 'Content-Security-Policy', 'X-Frame-Options', 'X-Accel-Redirect', 'Location', 'Content-Type', 'X-Addon-'] as $header) {
            yield $header => [static fn(): Answer => Answer::json([])->withHeader($header, 'x')];
        }
        yield 'two lines' => [static fn(): Answer => Answer::json([])->withHeader('ETag', "x\r\nSet-Cookie: a=b")];
        yield 'a line after it' => [static fn(): Answer => Answer::json([])->withHeader('ETag', "x\n")];
        yield 'a redirect\'s status' => [static fn(): Answer => Answer::json([], 302)];
        yield 'a redirect of another status' => [static fn(): Answer => Answer::redirect('/', 200)];
    }

    /** @param \Closure(): Answer $make */
    #[DataProvider('refusedAnswers')]
    public function testAnAnswerCannotSetWhatIsTheShops(\Closure $make): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $make();
    }

    public function testARedirectGoesNowhereElseAndIsNoAnswerForWhoIsLoggedIn(): void
    {
        $route = new Route('GET', '/bookings/onward', Access::Anyone);
        try {
            $this->called($route, static fn(): Answer => Answer::redirect('https://evil.example/'));
            self::fail('It sent the visitor on.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('evil.example', $e->getMessage());
        }

        $this->expectException(HttpException::class);
        $this->called($route, static fn(): Answer => Answer::redirect('/booked/'), loggedIn: true);
    }

    public function testAnAnswerForWhoIsLoggedInIsNotForACache(): void
    {
        $sent = $this->called(new Route('GET', '/bookings/mine', Access::Customer), static fn(): Answer => Answer::json([])->withHeader('Cache-Control', 'public'), loggedIn: true);

        self::assertFalse($sent->hasHeader('Cache-Control'));
    }

    public function testTheRequestHoldsItsFilesAndWhetherItsKeyOnlyReads(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'oc-test');
        self::assertIsString($path);
        file_put_contents($path, 'hello');
        $psr17 = new Psr17Factory();
        try {
            $sent = $this->called(
                new Route('POST', '/bookings/photos', Access::Orders),
                static fn(Request $request): array => [array_map(static fn(UploadedFile $file): array => [$file->name, $file->size, file_get_contents($file->path)], $request->files), $request->readOnly],
                files: ['photo' => new SentFile($psr17->createStreamFromFile($path), 5, \UPLOAD_ERR_OK, 'me.png'), 'empty' => new SentFile('', 0, \UPLOAD_ERR_NO_FILE)],
                readOnly: true,
            );
        } finally {
            unlink($path);
        }

        self::assertSame('[{"photo":["me.png",5,"hello"]},true]', (string) $sent->getBody());
    }

    public function testAFileThatDidNotArriveWholeIsRefusedBeforeTheRoute(): void
    {
        $this->expectException(HttpException::class);
        $this->called(new Route('POST', '/bookings/photos', Access::Orders), static fn(): never => self::fail('It was called.'), files: ['photo' => new SentFile('', 0, \UPLOAD_ERR_INI_SIZE)]);
    }

    public function testTheAssistantReadsTheAddOnsTextsAndNoneTakesTheShops(): void
    {
        $text = static fn(string $uri, string $name): AssistantText => new AssistantText($uri, $name, 'How bookings work', 'Read it first.', static fn(): string => '# Bookings');
        $registry = $this->registered(static fn(Registry $registry) => $registry->assistantText($text('bookings://guide', 'bookings_guide')));
        self::assertSame(['bookings_guide'], array_map(static fn(AssistantText $text): string => $text->name, $registry->assistantTexts()));

        foreach (['orillacart://shop', 'orillacart://rest-api', 'guide', "bookings://guide\n"] as $uri) {
            self::assertSame([], $this->registered(static fn(Registry $registry) => $registry->assistantText($text($uri, 'bookings_guide')))->assistantTexts(), $uri);
        }
    }

    /** @param \Closure(Registry): mixed $addOn */
    private function registered(\Closure $addOn): WordPressExtensions
    {
        return LoneRegistry::with($this->logger, [new readonly class ($addOn) implements Registrant {
            /** @param \Closure(Registry): mixed $addOn */
            public function __construct(private \Closure $addOn) {}

            public function register(Registry $registry): void
            {
                ($this->addOn)($registry);
            }
        }]);
    }

    /**
     * @param \Closure(Request): mixed $answer
     * @param array<string, string>    $params as they stand in the path sent
     * @param array<string, SentFile>  $files
     */
    private function called(Route $route, \Closure $answer, array $params = [], bool $loggedIn = false, array $files = [], bool $readOnly = false, bool $fromPage = false): ResponseInterface
    {
        $registry = $this->registered(static fn(Registry $registry) => $registry->route($route, $answer));
        self::assertCount(1, $registry->routes(), (string) json_encode($this->logger->records));
        $request = new ServerRequest($route->method, '/')->withUploadedFiles($files)->withAttribute(RouteDefinition::ATTRIBUTE, $registry->routes()[0]->definition);
        foreach ($params as $name => $value) {
            $request = $request->withAttribute($name, $value);
        }
        $psr17 = new Psr17Factory();
        $json = new JsonResponder(new SerializerFactory()->create(), $psr17, $psr17);
        $targets = new class implements RedirectTargets {
            public function sameSite(string $url): ?string
            {
                return str_starts_with($url, '/') ? $url : null;
            }
        };
        $scope = new readonly class ($readOnly) implements ReadOnlyRequest {
            public function __construct(private bool $readOnly) {}

            public function readOnly(): bool
            {
                return $this->readOnly;
            }

            public function byKey(): bool
            {
                return $this->readOnly;
            }
        };

        return new CallAddOnRoute(
            new AddOnRoutes($registry),
            new CountingRateLimiter(),
            new FakeAuthorization($loggedIn),
            new AddOnAnswers($json, new FileResponder($psr17, $psr17), new RedirectResponder($psr17), $targets),
            $scope,
            $this->page,
        )->handle($request->withAttribute(CsrfMiddleware::FROM_PAGE, $fromPage));
    }
}
