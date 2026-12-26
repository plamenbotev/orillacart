<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Background\GiveUp;
use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;
use OrillaCartExtensions\Packages\Application\ExtensionWork;
use OrillaCartExtensions\Packages\Application\FailingExtensions;
use OrillaCartExtensions\Packages\Application\ListedExtensions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\FakeSiteWords;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** An extension's handlers as jobs of the plugin in the shop's queue. */
final class ExtensionWorkTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "notes" { name: "Notes", needs: { } }
        on person_erased fn() { return "nothing" }
        job "down" fn(payload) { fail unavailable("the service is down") }
        job "wrong" fn(payload) { return 1 / 0 }
        job "fine" fn(payload) { return payload }
        every "hourly" fn() { return 1 }
        every "daily" fn() { return 1 }
        OCS;

    private PackageService $packages;
    private InMemoryPackageRepository $repository;
    private Scripts $scripts;
    private MockClock $clock;
    private InMemoryFailures $failures;
    /** @var list<array{string, array<mixed>, ?string}> */
    private array $pushed = [];

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-19 12:00:00');
        $transactions = new ImmediateTransactions();
        $catalog = HostCatalog::of(new Builtins()->functions());
        $this->packages = new PackageService($this->repository = new InMemoryPackageRepository($transactions), $this->scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $this->clock, new NullLogger(), $transactions, failures: $this->failures = new InMemoryFailures($transactions), settingRules: PlainSettingRules::make());
        $this->packages->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $this->packages->enable('notes', new EnablePackage($this->packages->package('notes')->filesDigest ?? ''));
    }

    public function testOnlyAServiceThatIsDownIsTriedAgain(): void
    {
        $work = $this->work();
        $work->run('notes', 'job fine', ['job', 'fine', 0], [['a' => 1]]);
        try {
            $work->run('notes', 'job down', ['job', 'down', 0], [null]);
            self::fail('It ran.');
        } catch (HandlerFailed $e) {
            self::assertSame(HandlerFailed::UNAVAILABLE, $e->kind, 'thrown on, so the shop tries again');
        }
        foreach ([['notes', ['job', 'wrong', 0]], ['notes', ['job', 'gone', 0]], ['notes', ['job', 'fine', 1]], ['notes', ['job']], ['absent', ['job', 'fine', 0]]] as [$extension, $declared]) {
            try {
                $work->run($extension, 'job', $declared, [null]);
                self::fail('It ran.');
            } catch (GiveUp $e) {
                self::assertStringContainsString($extension, $e->getMessage());
            }
        }
    }

    /** A worker reads the list of what runs once: by its row the extension was switched off since, and its files are anybody's. */
    public function testAJobOfAnExtensionSwitchedOffSinceRunsNothing(): void
    {
        $listed = self::createStub(ListedExtensions::class);
        $listed->method('listed')->willReturn([new ListedExtension('notes', 'Notes', PackageState::Enabled, Scripts::checksum(self::SCRIPT))]);
        $this->packages->disable('notes');
        $this->packages->writeFile('notes', 'main.ocs', str_replace('return payload', 'return 1 / 0', self::SCRIPT));

        $this->packages = new PackageService($this->repository, $this->scripts, $this->clock, new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make(), listedExtensions: $listed);
        $this->expectException(GiveUp::class);
        $this->expectExceptionMessage('switched off');
        $this->work()->run('notes', 'job fine', ['job', 'fine', 0], [null]);
    }

    public function testAScheduleIsPushedOnceInItsPeriodThoughTheLookComesEarly(): void
    {
        $work = $this->work();
        $work->schedules();
        $work->schedules();
        self::assertSame(['every hourly', 'every daily'], array_map(static fn(array $job): mixed => $job[1][1] ?? null, $this->pushed));
        self::assertSame(['every', 'hourly', 0], $this->pushed[0][1][2] ?? null, 'found again by what it declares');
        self::assertNotSame($this->pushed[0][2], $this->pushed[1][2]);

        // The shop's hourly look waited five minutes last time and none now.
        $this->clock->modify('+55 minutes');
        $work->schedules();
        self::assertSame('every hourly', $this->pushed[2][1][1] ?? null);
        self::assertCount(3, $this->pushed);
    }

    public function testHomeSaysHowManyFailedInTheLastDay(): void
    {
        $home = new FailingExtensions($this->failures, new FakeSiteWords(), $this->clock);
        self::assertSame([], $home->needsYou());

        $this->packages->failed('notes', 'job wrong', 'it broke');
        $this->packages->failed('notes', 'job down', 'it broke');
        self::assertSame(['1 extension failed in the last day'], array_column($home->needsYou(), 'text'));
        $this->work()->run('notes', 'job fine', ['job', 'fine', 0], [null]);

        $this->clock->modify('+25 hours');
        self::assertSame([], $home->needsYou());
    }

    /** The jobs screen shows what a job ended with to staff who may not read the extensions' runs. */
    public function testWhatAScriptSaidIsNotAmongTheJobsErrors(): void
    {
        foreach (['wrong', 'down'] as $job) {
            try {
                $this->work()->run('notes', 'job ' . $job, ['job', $job, 0], [null]);
                self::fail('It ran.');
            } catch (HandlerFailed|GiveUp $e) {
                self::assertSame('The extension "notes" failed (job ' . $job . '): its runs on the Extensions screen say why.', $e->getMessage());
                self::assertNull($e->getPrevious());
            }
        }
    }

    private function work(): ExtensionWork
    {
        $jobs = self::createStub(Jobs::class);
        $jobs->method('push')->willReturnCallback(function (string $job, array $arguments, ?\DateTimeImmutable $at, ?string $key): void {
            $this->pushed[] = [$job, $arguments, $key];
        });

        return new ExtensionWork($this->packages, new ScriptRunner(new Scripts(new Compiler($catalog = HostCatalog::of(new Builtins()->functions())), $catalog, new InMemoryScriptStore()), $this->packages, new NullLogger(), new ImmediateTransactions(), $this->clock), $jobs, $this->clock);
    }
}
