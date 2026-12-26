<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Platform\WordPress\Extensions\AddedRoute;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRouteHandler;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Http\ScriptedRouteRegistrant;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** The routes scripts declare, on the shop's registry as any plugin's: who may call each, and which are tools (PLAN 1305). */
final class ScriptedRoutesRegisteredTest extends TestCase
{
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new MemoryLogger();
    }

    public function testEachRouteIsOpenToWhomItSaysAndToNoOneElse(): void
    {
        $registry = $this->registry(<<<'OCS'
            route GET "/" { who: public } fn(request) { return {} }
            route POST "/ask" { who: public } fn(request) { return {} }
            route GET "/mine/{id}" { who: account } fn(request) { return {} }
            route POST "/mine/{id}" { who: account } fn(request) { return {} }
            route GET "/feed.xml" {} fn(request) { return {} }
            OCS);

        self::assertSame([
            ['GET', '/addons/x/shopx', 'public', null, true],
            ['POST', '/addons/x/shopx/ask', 'public', AddedRoute::GUARD_COUNTS_ITSELF, true],
            ['GET', '/addons/x/shopx/mine/{id}', Capability::ACCOUNT, null, true],
            ['POST', '/addons/x/shopx/mine/{id}', Capability::ACCOUNT, null, true],
            ['GET', '/addons/x/shopx/feed.xml', Capability::MANAGE_SHOP, null, true],
        ], array_map(static fn(AddedRoute $route): array => [$route->definition->methods[0], $route->definition->path, $route->definition->isPublic() ? 'public' : $route->definition->capability, $route->definition->guard, $route->definition->keys], $registry->routes()));
        foreach ($registry->routes() as $route) {
            self::assertSame($route->definition->methods[0] !== 'GET', $route->definition->needsNonce($route->definition->methods[0]));
        }
        self::assertSame([], $this->logger->records);
    }

    public function testARouteOfTheStaffTakesTheRightItNamesAndAWordOfNoneRunsNothing(): void
    {
        $words = Capability::words();
        $registry = $this->registry(implode("\n", array_map(static fn(string $word): string => "route POST \"/{$word}\" { who: manager, right: {$word} } fn(request) { return {} }", $words)));

        self::assertCount(\count($words), $registry->routes(), (string) json_encode($this->logger->records));
        foreach ($registry->routes() as $at => $route) {
            self::assertSame(Capability::named($words[$at]), $route->definition->capability, $words[$at]);
        }
        foreach (['anyone', 'customer', 'public', 'account', 'read', 'full_manager', 'staff'] as $word) {
            self::assertSame([], $this->registry("route POST \"/open\" { who: manager, right: {$word} } fn(request) { return {} }")->routes(), $word);
        }
    }

    public function testOnePathTheShopCannotAnswerLeavesTheOthersAndTheFirstOfTwoAlikeAnswers(): void
    {
        $registry = $this->registry(<<<'OCS'
            route GET "/{_orillacart_via}" { who: public } fn(request) { return {} }
            route GET "/{day}" { who: public } fn(request) { return {} }
            route GET "/{id}" { who: manager } fn(request) { return {} }
            route GET "/last" { who: public } fn(request) { return {} }
            OCS);

        self::assertSame(['/addons/x/shopx/{day}', '/addons/x/shopx/last'], array_map(static fn(AddedRoute $route): string => $route->definition->path, $registry->routes()));
        self::assertSame([], $registry->assistantTools());
    }

    public function testTheRoutesOfManagersAreToolsUnlessTheySayNot(): void
    {
        $registry = $this->registry(<<<'OCS'
            route GET "/open" { who: public } fn(request) { return {} }
            route GET "/report" { who: manager, right: view_reports, title: "Report", description: "Reads it" } fn(request) { return {} }
            route DELETE "/things/{id}" { who: manager } fn(request) { return {} }
            route POST "/hidden" { who: manager, tool: false } fn(request) { return {} }
            route POST "/refund" { who: manager, tool: "give_back", risk: money } fn(request) { return {} }
            OCS);

        $tools = $registry->assistantTools();
        self::assertSame([
            ['x_shopx_get_report', 'Report', true, null, Capability::VIEW_REPORTS],
            ['x_shopx_delete_things_id', 'Shopx delete things id', false, 'deleting', Capability::MANAGE_SHOP],
            ['x_shopx_give_back', 'Shopx give back', false, 'money', Capability::MANAGE_SHOP],
        ], array_map(static fn($tool): array => [$tool->name(), $tool->title(), $tool->readOnly(), $tool->risk(), $tool->capability()], $tools));
        self::assertSame(['params'], $tools[1]->inputSchema()['required']);
    }

    private function registry(string $routes): WordPressExtensions
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $at = new \DateTimeImmutable('2026-12-22');
        $package = new Package('shopx', 'Shop X', $at);
        $package->write('main.ocs', "extension \"shopx\" { name: \"Shop X\" }\non person_erased fn() { return \"nothing\" }\n" . $routes . "\n", $at);
        $package->enable([], [], $at);
        $packages = self::createStub(PackageRepository::class);
        $packages->method('all')->willReturn([$package]);
        $packages->method('find')->willReturn($package);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $service = new PackageService($packages, $scripts, $clock = new MockClock('2026-12-22 12:00:00'), $this->logger, new ImmediateTransactions());
        $scripted = new ScriptedRoutes($service);
        $handler = new ScriptedRouteHandler($scripted, new ScriptRunner($scripts, $service, $this->logger, new ImmediateTransactions(), $clock));

        return LoneRegistry::with($this->logger, [new ScriptedRouteRegistrant($scripted, $handler, self::createStub(CallerRights::class), $service, static fn(): never => throw new \LogicException('No route is called.'))->register(...)]);
    }
}
