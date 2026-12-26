<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\Host\RespondFunctions;
use OrillaCartExtensions\Packages\Application\PackageRefusals;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\RedirectTargets;
use OrillaCartExtensions\Packages\Application\RouteAnswers;
use OrillaCartExtensions\Packages\Application\ScriptedRouteHandler;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Http\ScriptedRouteAnswers;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Tests\Fixtures\Packages\FakeSiteWords;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\MarkupInMemory;
use OrillaCartExtensions\Tests\Fixtures\Scripting\TemplatesInMemory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** What a scripted route is given of a request, and what each of its answers becomes (PLAN 1305). */
final class ScriptedRouteAnswersTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "shopx" { name: "Shop X", needs: { http: ["pay.example.com"] } }
        on person_erased fn() { return "nothing" }
        route POST "/seen/{name}" { who: public, limit: none } fn(request) { return { request: request } }
        route POST "/hook" { who: public, headers: ["X-Acme-Signature"] } fn(request) { return { request: request } }
        route GET "/kept" { who: public, cache: 60 } fn(request) { return { colour: request.query.colour ?? "", headers: request.headers } }
        route GET "/site" { who: public } fn(request) { return respond.redirect("/thanks") }
        route GET "/pay" { who: public } fn(request) { return respond.redirect("https://pay.example.com/7", 307) }
        route GET "/no" { who: public } fn(request) { return respond.error(418, "No tea.") }
        route GET "/away" { who: public } fn(request) { return respond.error(503, "Later.") }
        route GET "/down" { who: public } fn(request) { fail unavailable("10.0.3.7 did not answer") }
        route GET "/down/ours" { who: account } fn(request) { fail unavailable("10.0.3.7 did not answer") }
        route GET "/down/staff" { who: manager } fn(request) { fail unavailable("10.0.3.7 did not answer") }
        OCS;

    public function testAHandlerGetsTheRequestWithoutTheHeadersThatSayWhoAsks(): void
    {
        $answer = $this->answer(new Request('POST', ['name' => 'ada'], ['x' => '1'], ['a' => 1], '{"a":1}', ['user-agent' => 'Test', 'cookie' => 'secret', 'authorization' => 'Bearer secret', 'x-wp-nonce' => 'secret'], null, []), '/x/shopx/seen/{name}');

        self::assertStringNotContainsString('secret', (string) json_encode($answer->data));
        self::assertEquals(
            ['method' => 'POST', 'path' => 'shopx/seen/{name}', 'params' => ['name' => 'ada'], 'query' => ['x' => '1'], 'body' => ['a' => 1], 'raw' => '{"a":1}', 'user' => ['id' => null, 'logged_in' => false, 'manager' => false, 'rights' => []]],
            array_diff_key($this->seen($answer), ['headers' => true]),
        );
        $text = $this->answer(new Request('POST', ['name' => 'ada'], [], [], 'a=1', [], null, []), '/x/shopx/seen/{name}');
        self::assertSame(['a=1', 'a=1'], [$this->seen($text)['body'], $this->seen($text)['raw']], 'a body that is no JSON is given as it came');
    }

    public function testARouteReadsTheHeadersItNamesAndNoOtherRouteDoes(): void
    {
        $sent = new Request('POST', ['name' => 'ada'], [], [], '', ['x-acme-signature' => 'abc', 'x-other-signature' => 'def', 'cookie' => 'secret', 'stripe-signature' => 't=1'], null, []);

        self::assertEquals(['x-acme-signature' => 'abc', 'stripe-signature' => 't=1'], $this->seen($this->answer($sent, '/x/shopx/hook'))['headers']);
        self::assertEquals(['stripe-signature' => 't=1'], $this->seen($this->answer($sent, '/x/shopx/seen/{name}'))['headers']);
    }

    public function testAVisitorsAnswerIsKeptAndASignedInCallersIsNot(): void
    {
        $ask = fn(string $colour, ?int $user = null): Answer => $this->answer(new Request('GET', [], ['colour' => $colour], [], '', ['user-agent' => 'Test'], $user, []), '/x/shopx/kept');

        self::assertSame(['miss', 'hit', 'miss', null], array_map(static fn(Answer $answer): ?string => $answer->headers['x-addon-cache'] ?? null, [$first = $ask('red'), $second = $ask('red'), $ask('blue'), $ask('red', 7)]));
        self::assertEquals($first->data, $second->data);
        self::assertStringNotContainsString('Test', (string) json_encode($first->data), 'one visitor\'s browser is not in what others get');
    }

    public function testARedirectGoesOnlyWhereTheScriptMaySendAndNeverForWhoIsSignedIn(): void
    {
        $go = fn(string $path, ?int $user = null): Answer => $this->answer(new Request('GET', [], [], [], '', [], $user, []), $path);

        self::assertSame(['/thanks', 302, []], [$go('/x/shopx/site')->url, $go('/x/shopx/site')->status, $go('/x/shopx/site')->hosts]);
        self::assertSame(['https://pay.example.com/7', 307, ['pay.example.com']], [$go('/x/shopx/pay')->url, $go('/x/shopx/pay')->status, $go('/x/shopx/pay')->hosts]);
        try {
            $go('/x/shopx/site', 7);
            self::fail('A signed-in caller was sent on.');
        } catch (Refused $e) {
            self::assertSame([409, 'orillacart_extension_refused'], [$e->status, $e->errorCode]);
        }
    }

    public function testAnErrorIsInTheShopsShape(): void
    {
        $away = $this->answer(new Request('GET', [], [], [], '', [], null, []), '/x/shopx/away');
        self::assertSame([503, ['code' => 'orillacart_extension_failed', 'message' => 'Later.', 'data' => ['status' => 503]]], [$away->status, $away->data]);

        $said = fn(string $route): mixed => ((array) $this->answer(new Request('GET', [], [], [], '', [], null, []), '/x/shopx/' . $route)->data)['message'] ?? null;
        self::assertSame('This is not available right now. Try again in a moment.', $said('down'));
        self::assertSame('This is not available right now. Try again in a moment.', $said('down/ours'));
        self::assertSame('10.0.3.7 did not answer', $said('down/staff'), 'the manager hears which server it was');

        $this->expectExceptionObject(new Refused('No tea.', 418, 'orillacart_extension_refused'));
        $this->answer(new Request('GET', [], [], [], '', [], null, []), '/x/shopx/no');
    }

    private ?ScriptedRouteAnswers $answers = null;

    private function answer(Request $request, string $path): Answer
    {
        return ($this->answers ??= $this->answers())->answer($request, $path);
    }

    /** @return array<array-key, mixed> the request as the handler had it */
    private function seen(Answer $answer): array
    {
        $data = json_decode((string) json_encode($answer->data), true);
        self::assertIsArray($data);
        self::assertIsArray($data['request']);

        return $data['request'];
    }

    private function answers(): ScriptedRouteAnswers
    {
        $targets = self::createStub(RedirectTargets::class);
        $targets->method('sameSite')->willReturnCallback(static fn(string $url): ?string => str_starts_with($url, '/') ? $url : null);
        $catalog = HostCatalog::of([...new Builtins()->functions(), ...new RespondFunctions($targets, new Views(new TemplatesInMemory('page'), MarkupInMemory::with()))->functions()]);
        $at = new \DateTimeImmutable('2026-12-22');
        $package = new Package('shopx', 'Shop X', $at);
        $package->write('main.ocs', self::SCRIPT, $at);
        $package->enable(['http:pay.example.com'], ['http:pay.example.com'], $at);
        $packages = self::createStub(PackageRepository::class);
        $packages->method('all')->willReturn([$package]);
        $packages->method('find')->willReturn($package);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $service = new PackageService($packages, $scripts, $clock = new MockClock('2026-12-22 12:00:00'), new NullLogger(), new ImmediateTransactions());
        $kept = new class implements RouteAnswers {
            /** @var array<string, array{status: int, body: array<string, mixed>}> */
            private array $kept = [];

            public function get(string $extension, string $build, string $path, array $query): ?array
            {
                return $this->kept[serialize([$extension, $build, $path, $query])] ?? null;
            }

            public function set(string $extension, string $build, string $path, array $query, array $answer, int $seconds): void
            {
                $this->kept[serialize([$extension, $build, $path, $query])] = $answer;
            }
        };
        $handler = new ScriptedRouteHandler(new ScriptedRoutes($service), new ScriptRunner($scripts, $service, new NullLogger(), new ImmediateTransactions(), $clock));

        return new ScriptedRouteAnswers($handler, LimitsInMemory::with(static fn(): null => null), self::createStub(CallerRights::class), new PackageRefusals(new FakeSiteWords()), $kept);
    }
}
