<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use OrillaCart\Agents\Application\Dto\AgentSales;
use OrillaCart\Notifications\Application\Dto\EmailPreviewView;
use OrillaCart\Ordering\Application\Dto\OrderPageView;
use OrillaCart\Ordering\Application\Dto\OrderSummaryView;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\HttpKernel;
use OrillaCart\Shared\Http\Middleware\AuthorizationMiddleware;
use OrillaCart\Shared\Http\Middleware\CsrfMiddleware;
use OrillaCart\Shared\Http\Middleware\ErrorMiddleware;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\ActionDispatcher;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Http\Security\RouteAccess;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ShownRights;
use OrillaCart\Shared\Security\Shows;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\Http\FakeCsrfProtection;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * A view names the right it needs (design 79, decision 6), and the answer is refused to a member of staff without
 * it, whichever route made it.
 */
final class ShownViewsTest extends TestCase
{
    private FakeAuthorization $authorization;
    /** @var object|array<string, mixed> */
    private object|array $answer = [];
    /** Whether the action writes its answer as given, the view normalized inside it (JsonResponder::exact()). */
    private bool $exact = false;
    /** How the action fails with the view in its error's details: thrown, answered, or not at all. */
    private ?string $fails = null;

    protected function setUp(): void
    {
        $this->authorization = new FakeAuthorization(true, [Capability::STAFF, Capability::SETTINGS, Capability::VIEW_SETTINGS], 7);
    }

    public function testEveryViewNamesTheRightItNeeds(): void
    {
        $root = \dirname(__DIR__, 4) . '/src/';
        // Every answer's shape: a view, a page of them, a report, an overview, wherever its Dto folder is (PLAN 1154:
        // only *View.php was read, so a page or a report of records named no right).
        $views = array_filter(
            [...self::files($root . '*/Application/Dto/*.php'), ...self::files($root . '*/Application/*/Dto/*.php')],
            static fn(string $file): bool => preg_match('/(?:View|Page|Report|Overview)\.php$/', $file) === 1,
        );
        $files = [...$views, $root . 'Shared/Extension/SettingsTestView.php'];
        self::assertGreaterThan(100, \count($files));
        $missing = [];
        foreach ($files as $file) {
            $class = 'OrillaCart\\' . str_replace('/', '\\', substr($file, \strlen($root), -\strlen('.php')));
            self::assertTrue(class_exists($class), $class);
            if (new \ReflectionClass($class)->getAttributes(Shows::class) === []) {
                $missing[] = $class;
            }
        }

        self::assertSame([], $missing, 'Name the right each view needs: #[Shows(Capability::…)] for a record of its own right (orders, customers), #[Shows(Shows::ROUTES_RIGHT)] for what the route\'s right covers.');
    }

    public function testTheRightsOfViewsHeldDeepInsideAnAnswerCount(): void
    {
        self::assertSame([Capability::VIEW_ORDERS], ShownRights::of(['page' => new OrderPageView([$this->summary()], 1, 1, 1)]));
        self::assertSame([], ShownRights::of(new EmailPreviewView('shop@example.com', 'Welcome', '<p>Hi</p>', 'Hi')));
        self::assertSame([Capability::VIEW_ORDERS], ShownRights::of(new EmailPreviewView('shop@example.com', 'Your order', '<p>Lamp</p>', 'Lamp', 1001)), 'an email preview needs the orders\' right only when it shows an order');
        self::assertSame([Capability::VIEW_REPORTS], ShownRights::of(['days' => 30, 'sales' => new AgentSales('EUR', ['agent.example' => ['orders' => 2, 'total' => '20.00']])]), 'the agents\' sales are the reports\' (PLAN 1152)');
    }

    public function testAnOrderIsRefusedToStaffWithoutTheOrdersRightWhicheverRouteMadeIt(): void
    {
        $this->answer = new EmailPreviewView('ada@example.com', 'Your order #1001', '<p>Ada Lovelace, 12 Analytical Way</p>', '', 1001);

        $response = $this->send('POST', $this->route(['POST'], Capability::SETTINGS, changes: false));

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('Ada', (string) $response->getBody());

        $this->authorization->capabilities[] = Capability::VIEW_ORDERS;
        $allowed = $this->send('POST', $this->route(['POST'], Capability::SETTINGS, changes: false));
        self::assertSame(200, $allowed->getStatusCode());
        self::assertStringContainsString('Ada', (string) $allowed->getBody());
        self::assertFalse($allowed->hasHeader(JsonResponder::SHOWS), 'the header stays inside the shop');
    }

    /**
     * PLAN 1152: an answer written as given (exact()), with views normalized into it, skipped the check, and the
     * agents' sales went to staff who may only see the settings.
     */
    public function testAnAnswerWrittenAsGivenNamesTheRightsOfTheViewsNormalizedIntoIt(): void
    {
        $this->exact = true;
        $this->answer = new EmailPreviewView('ada@example.com', 'Your order #1001', '<p>Ada Lovelace, 12 Analytical Way</p>', '', 1001);

        $response = $this->send('GET', $this->route(['GET'], Capability::VIEW_SETTINGS));

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('Ada', (string) $response->getBody());

        $this->authorization->capabilities[] = Capability::VIEW_ORDERS;
        $allowed = $this->send('GET', $this->route(['GET'], Capability::VIEW_SETTINGS));
        self::assertSame(200, $allowed->getStatusCode());
        self::assertStringContainsString('12 Analytical Way', (string) $allowed->getBody());
    }

    /**
     * PLAN 1165: an error's details (the record that conflicted, what was refused) were never held to the rights of
     * the views in them: a route of the settings could hand out an order in a 409. They pass the same check as an
     * answer, thrown or answered.
     */
    public function testAnErrorsDetailsAreHeldToTheRightsOfTheViewsInThem(): void
    {
        $this->answer = new EmailPreviewView('ada@example.com', 'Your order #1001', '<p>Ada Lovelace, 12 Analytical Way</p>', '', 1001);
        foreach (['thrown', 'answered'] as $fails) {
            $this->fails = $fails;
            $this->authorization = new FakeAuthorization(true, [Capability::STAFF, Capability::SETTINGS, Capability::VIEW_SETTINGS], 7);

            $refused = $this->send('POST', $this->route(['POST'], Capability::SETTINGS));
            self::assertSame(403, $refused->getStatusCode(), $fails);
            self::assertStringNotContainsString('Ada', (string) $refused->getBody(), $fails);
            self::assertFalse($refused->hasHeader(JsonResponder::SHOWS), $fails);

            $this->authorization->capabilities[] = Capability::VIEW_ORDERS;
            $allowed = $this->send('POST', $this->route(['POST'], Capability::SETTINGS));
            self::assertSame(409, $allowed->getStatusCode(), $fails);
            self::assertStringContainsString('12 Analytical Way', (string) $allowed->getBody(), $fails);
            self::assertFalse($allowed->hasHeader(JsonResponder::SHOWS), $fails . ': the header stays inside the shop');
        }
    }

    public function testAnErrorWithoutViewsInItsDetailsNeedsNoRight(): void
    {
        $this->fails = 'thrown';
        $this->answer = ['field' => 'name'];

        $response = $this->send('POST', $this->route(['POST'], Capability::SETTINGS));

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('"field":"name"', (string) $response->getBody());
    }

    public function testACustomersOwnOrderAndAPublicReceiptProveWhoseRecordItIsThemselves(): void
    {
        $this->authorization = new FakeAuthorization(true, [Capability::ACCOUNT], 9);
        $this->answer = new OrderPageView([$this->summary()], 1, 1, 1);

        self::assertSame(200, $this->send('GET', $this->route(['GET'], Capability::ACCOUNT))->getStatusCode());
        self::assertSame(200, $this->send('GET', $this->route(['GET'], Route::PUBLIC))->getStatusCode());
    }

    public function testARouteThatChangesAndThenShowsWhatItsRightDoesNotCoverIsAMistakeOfTheCode(): void
    {
        $this->answer = $this->summary();
        $route = $this->route(['POST'], Capability::SETTINGS);
        $access = new RouteAccess($this->authorization);

        $this->expectException(ContractBroken::class);
        $access->checkShown($route, 'POST', ShownRights::of($this->answer));
    }

    public function testARouteCanAskBeforeItShows(): void
    {
        $access = new RouteAccess($this->authorization);

        self::assertFalse($access->mayShow($this->summary()));
        self::assertTrue($access->mayShow(new EmailPreviewView('shop@example.com', 'Welcome', '', '')));
    }

    private function summary(): OrderSummaryView
    {
        return new OrderSummaryView(1001, 'processing', 'Ada Lovelace', 'ada@example.com', 3, 1, '20.00', 'EUR', 'Bank transfer', '2026-12-19T10:00:00+00:00');
    }

    /** @param list<string> $methods */
    private function route(array $methods, string $capability, bool $changes = true): RouteDefinition
    {
        return new RouteDefinition('shown', '/shown', $methods, $capability, Route::REST_NONCE, changes: $changes);
    }

    private function send(string $method, RouteDefinition $route): ResponseInterface
    {
        $request = new ServerRequest($method, '/wp-json/orillacart/v1/shown', ['X-WP-Nonce' => 'good-token'])->withAttribute(RouteDefinition::ATTRIBUTE, $route);
        $psr17 = new Psr17Factory();
        $responder = new JsonResponder(new SerializerFactory()->create(), $psr17, $psr17);
        $kernel = new HttpKernel(
            new ErrorMiddleware($responder, new MemoryLogger(), new GettextTranslations(), new RouteAccess($this->authorization)),
            new AuthorizationMiddleware(new RouteAccess($this->authorization)),
            new CsrfMiddleware(new FakeCsrfProtection(['wp_rest' => 'good-token'])),
            [],
            new ActionDispatcher(new ServiceLocator(['shown' => fn(): RequestHandlerInterface => $this->action($responder, $this->exact, $this->fails)])),
        );

        return $kernel->handle($request);
    }

    /** An action that answers with the view it is given, or fails with it in its error's details. */
    private function action(JsonResponder $responder, bool $exact, ?string $fails): RequestHandlerInterface
    {
        return new readonly class ($responder, $this->answer, $exact, $fails) implements RequestHandlerInterface {
            /** @param object|array<string, mixed> $answer */
            public function __construct(private JsonResponder $responder, private object|array $answer, private bool $exact, private ?string $fails) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $details = ['current' => $this->responder->normalized($this->answer)];

                return match ($this->fails) {
                    'thrown' => throw new HttpException(409, 'orillacart_changed', 'It was changed meanwhile.', $details),
                    'answered' => $this->responder->error(409, 'orillacart_changed', 'It was changed meanwhile.', $details),
                    default => $this->exact ? $this->responder->exact(['view' => $this->responder->normalized($this->answer)]) : $this->responder->ok($this->answer),
                };
            }
        };
    }

    /** @return list<string> */
    private static function files(string $pattern): array
    {
        $files = glob($pattern);

        return $files === false ? [] : $files;
    }
}
