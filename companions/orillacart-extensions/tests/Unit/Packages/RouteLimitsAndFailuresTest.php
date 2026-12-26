<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\FailureView;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\FrameErrors;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryRunLog;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * An extension that fails is said to the owner and goes on.
 * And a route's `cache` and `limit` are pointed out where they do nothing, and so is a file a frame would
 * load that the extension does not have (design 83).
 */
final class RouteLimitsAndFailuresTest extends TestCase
{
    private Package $package;
    private InMemoryFailures $failures;
    private MockClock $clock;

    protected function setUp(): void
    {
        $at = new \DateTimeImmutable('2026-11-13');
        $this->package = new Package('shopx', 'Shop X', $at);
        $this->package->write('main.ocs', "extension \"shopx\" { name: \"Shop X\" }\non person_erased fn() { return \"nothing\" }\n", $at);
        $this->package->enable([], [], $at);
        $this->failures = new InMemoryFailures();
        $this->clock = new MockClock('2026-11-13 12:00:00');
    }

    /** Whoever sends it, however often and from however many places: the extension goes on. */
    public function testNoNumberOfFailuresSwitchesAnExtensionOffAndEachIsWrittenOnceAMinute(): void
    {
        $service = $this->service();
        for ($i = 0; $i < 50; ++$i) {
            $service->failed('shopx', 'route GET /q', 'Division by zero');
        }
        $service->failed('shopx', 'on order_paid', 'Division by zero');
        self::assertSame(PackageState::Enabled, $this->package->state());
        self::assertSame([['on order_paid', 1], ['route GET /q', 1]], $this->failed());

        $this->clock->modify('+2 minutes');
        $service->failed('shopx', 'route GET /q', 'Division by zero');
        self::assertSame([['route GET /q', 2], ['on order_paid', 1]], $this->failed());
        self::assertSame($this->failed(), array_map(static fn(FailureView $one): array => [$one->what, $one->times], $service->all()[0]->failures));

        $service->enable('shopx', new EnablePackage($service->package('shopx')->filesDigest ?? '', []));
        self::assertSame([], $this->failed(), 'enabled again, what failed was of the files before');
    }

    /** What a visitor's browser says of a frame's script is to be read, and stops nothing. */
    public function testAFramesErrorsAreKeptAFewAnHour(): void
    {
        $runs = new InMemoryRunLog();
        $limits = LimitsInMemory::with(ExtensionLimits::register(...));
        $errors = new FrameErrors($this->packages(), $runs, $limits, new ImmediateTransactions(), new MockClock('2026-12-25 12:00:00'));

        $errors->report('shopx', 'TypeError: x is null', 'shopx/gift.js:12');
        $errors->report('other', 'TypeError: x is null', 'other/gift.js:12');
        $errors->report('shopx', '', 'shopx/gift.js:12');
        $errors->report('shopx', 'TypeError: x is null', 'shopx/gift.js:12');
        self::assertCount(1, $runs->recent('shopx'));
        self::assertSame([], $runs->recent('other'));
        self::assertSame(['script shopx/gift.js:12', ExtensionRun::BROWSER, 'TypeError: x is null'], [$runs->recent('shopx')[0]->what(), $runs->recent('shopx')[0]->outcome(), $runs->recent('shopx')[0]->message()]);

        for ($i = 0; $i < 40; ++$i) {
            $errors->report('shopx', "Error {$i}", '');
        }
        self::assertCount(4, $runs->recent('shopx'), 'the same words are one, and one visitor pushes nothing out of the list');
        self::assertSame([], $this->failed());

        $this->package->disable($this->package->createdAt());
        $quiet = new InMemoryRunLog();
        new FrameErrors($this->packages(), $quiet, LimitsInMemory::with(ExtensionLimits::register(...)), new ImmediateTransactions(), new MockClock())->report('shopx', 'Error', '');
        self::assertSame([], $quiet->recent('shopx'));
    }

    public function testARoutesCacheAndLimitArePointedOutWhereTheyDoNothing(): void
    {
        $script = <<<'OCS'
            extension "shopx" { name: "Shop X" }
            on person_erased fn() { return "nothing" }
            route GET "/list" { who: public, cache: 300 } fn(request) { return {} }
            route POST "/code" { who: public, limit: 20 } fn(request) { return {} }
            route POST "/hook" { who: public, limit: none } fn(request) { return {} }
            route POST "/save" { who: manager, cache: 60 } fn(request) { return {} }
            route GET "/read" { who: public, limit: 5 } fn(request) { return {} }
            route GET "/long" { who: public, cache: 99999 } fn(request) { return {} }
            OCS;
        $findings = $this->service()->writeFile('shopx', 'main.ocs', $script)->findings ?? [];

        self::assertCount(3, $findings, implode("\n", $findings));
        self::assertStringContainsString('cache: seconds (1 to 3600) keeps a visitor\'s answer from a public GET route; POST /save', $findings[0]);
        self::assertStringContainsString('(line 6, column 1)', $findings[0]);
        self::assertStringContainsString('limit: n (1 to 100000 in 10 minutes) or limit: none counts each caller of a public route that changes something; GET /read', $findings[1]);
        self::assertStringContainsString('GET /long', $findings[2]);
    }

    public function testTheFilesAFrameLoadsAreTheExtensionsOwn(): void
    {
        $at = new \DateTimeImmutable('2026-12-22');
        $this->package->write('templates/screen.html', '<p>{{ "Hello" }}</p>', $at);
        $this->package->write('assets/screen.js', 'void 0', $at);
        $script = <<<'OCS'
            extension "shopx" { name: "Shop X", needs: { assets: serve } }
            on person_erased fn() { return "nothing" }
            admin_page "/fine" { title: "Fine", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }
            admin_page "/gone" { title: "Gone", template: "screen.html", assets: ["missing.css"] } fn(request) { return {} }
            admin_page "/odd" { title: "Odd", template: "screen.html", assets: ["picture.svg"] } fn(request) { return {} }
            OCS;
        $findings = $this->service()->writeFile('shopx', 'main.ocs', $script)->findings ?? [];

        self::assertCount(2, $findings, implode("\n", $findings));
        self::assertStringContainsString('admin_page "/gone" names assets "missing.css", a file the extension does not have: add assets/missing.css', $findings[0]);
        self::assertStringContainsString('(line 4, column 1)', $findings[0]);
        self::assertStringContainsString('admin_page "/odd": assets names a file under assets/ ending in .js or .css, not "picture.svg"', $findings[1]);
    }

    private function service(): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        return new PackageService($this->packages(), new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $this->clock, new NullLogger(), new ImmediateTransactions(), failures: $this->failures, settingRules: PlainSettingRules::make());
    }

    private function packages(): PackageRepository
    {
        return new class ($this->package) implements PackageRepository {
            public function __construct(private readonly Package $package) {}

            public function all(): array
            {
                return [$this->package];
            }

            public function find(string $slug): ?Package
            {
                return $slug === $this->package->slug() ? $this->package : null;
            }

            public function locked(string $slug): ?Package
            {
                return $this->find($slug);
            }

            public function save(Package $package): void {}

            public function remove(Package $package): void {}
        };
    }

    /** @return list<array{string, int}> which functions failed, and how often */
    private function failed(): array
    {
        return array_map(static fn(FailedFunction $one): array => [$one->what, $one->times], $this->failures->since(new \DateTimeImmutable('2026-11-01')));
    }
}
