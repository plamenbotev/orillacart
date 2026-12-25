<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\AnonymousCaller;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\FrameErrors;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryRunLog;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Design 74: an anonymous caller's failures count once an hour each towards stopping an extension, so no visitor
 * switches one off for everyone by sending what it breaks on ten times; staff, jobs and the command line count in
 * full. And a route's `cache` and `limit` are pointed out where they do nothing, and so is a file a frame would
 * load that the extension does not have (design 83).
 */
final class RouteLimitsAndFailuresTest extends TestCase
{
    private Package $package;
    private ?string $caller = null;

    protected function setUp(): void
    {
        $at = new \DateTimeImmutable('2026-11-13');
        $this->package = new Package('shopx', 'Shop X', $at);
        $this->package->write('main.ocs', "extension \"shopx\" { name: \"Shop X\" }\n", $at);
        $this->package->enable([], [], $at);
    }

    public function testOneVisitorsFailuresCountOnceAnHour(): void
    {
        $service = $this->service();
        $this->caller = 'ip:203.0.113.7';
        for ($i = 0; $i < Package::FAILURES_TO_STOP * 2; ++$i) {
            $service->failed('shopx', 'Division by zero');
        }
        self::assertSame(1, $this->package->failures(), 'the same visitor again is logged, not counted');

        for ($i = 1; $i < Package::FAILURES_TO_STOP; ++$i) {
            $this->caller = 'ip:203.0.113.' . (10 + $i);
            $service->failed('shopx', 'Division by zero');
        }
        self::assertSame(PackageState::Stopped, $this->package->state(), 'ten visitors in a row meet a real failure');
    }

    public function testStaffJobsAndTheCommandLineCountInFull(): void
    {
        $service = $this->service();
        $this->caller = null;
        for ($i = 0; $i < Package::FAILURES_TO_STOP; ++$i) {
            $service->failed('shopx', 'Division by zero');
        }
        self::assertSame(PackageState::Stopped, $this->package->state());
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
        self::assertCount(1, $runs->recent('shopx'));
        self::assertSame([], $runs->recent('other'));
        self::assertSame(['script shopx/gift.js:12', ExtensionRun::ERROR, 'TypeError: x is null'], [$runs->recent('shopx')[0]->what(), $runs->recent('shopx')[0]->outcome(), $runs->recent('shopx')[0]->message()]);

        for ($i = 0; $i < 40; ++$i) {
            $errors->report('shopx', "Error {$i}", '');
        }
        self::assertCount(5, $runs->recent('shopx'), 'one visitor pushes nothing out of the list');
        self::assertSame(0, $this->package->failures());

        $this->package->disable($this->package->createdAt());
        $quiet = new InMemoryRunLog();
        new FrameErrors($this->packages(), $quiet, LimitsInMemory::with(ExtensionLimits::register(...)), new ImmediateTransactions(), new MockClock())->report('shopx', 'Error', '');
        self::assertSame([], $quiet->recent('shopx'));
    }

    public function testARoutesCacheAndLimitArePointedOutWhereTheyDoNothing(): void
    {
        $script = <<<'OCS'
            extension "shopx" { name: "Shop X" }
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
        self::assertStringContainsString('(line 5, column 1)', $findings[0]);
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
            admin_page "/fine" { title: "Fine", template: "screen.html", assets: ["screen.js"] } fn(request) { return {} }
            admin_page "/gone" { title: "Gone", template: "screen.html", assets: ["missing.css"] } fn(request) { return {} }
            admin_page "/odd" { title: "Odd", template: "screen.html", assets: ["picture.svg"] } fn(request) { return {} }
            OCS;
        $findings = $this->service()->writeFile('shopx', 'main.ocs', $script)->findings ?? [];

        self::assertCount(2, $findings, implode("\n", $findings));
        self::assertStringContainsString('admin_page "/gone" names assets "missing.css", a file the extension does not have: add assets/missing.css', $findings[0]);
        self::assertStringContainsString('(line 3, column 1)', $findings[0]);
        self::assertStringContainsString('admin_page "/odd": assets names a file under assets/ ending in .js or .css, not "picture.svg"', $findings[1]);
    }

    private function service(): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $caller = new class ($this) implements AnonymousCaller {
            public function __construct(private readonly RouteLimitsAndFailuresTest $test) {}

            public function who(): ?string
            {
                return $this->test->caller();
            }
        };

        return new PackageService($this->packages(), new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-11-13 12:00:00'), new NullLogger(), new ImmediateTransactions(), callers: $caller, limits: LimitsInMemory::with(ExtensionLimits::register(...)), settingRules: PlainSettingRules::make());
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

    public function caller(): ?string
    {
        return $this->caller;
    }
}
