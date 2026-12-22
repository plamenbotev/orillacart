<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Application\Dto\EnablePackage;
use OrillaCart\Packages\Application\Dto\InstallPackage;
use OrillaCart\Packages\Application\Dto\PackageExport;
use OrillaCart\Packages\Application\Dto\RunFunction;
use OrillaCart\Packages\Application\Dto\SavePackageSettings;
use OrillaCart\Packages\Application\ObjectStore;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\RolledBackTests;
use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Packages\Application\ScriptRunner;
use OrillaCart\Packages\Domain\HandlerFailed;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Dto\TestResult;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Every change to an extension is saved inside a transaction (design 79, PLAN 1066): the repository and the run
 * log here refuse a write outside one, as the database's contract does. Before, each of these saved on its own.
 */
final class PackageChangesInTransactionsTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "notes" { name: "Notes", needs: { } }
        settings { colour: text { label: "Colour" } }
        fn hello() { return "hello" }
        fn boom() { return 1 / 0 }
        OCS;

    private ImmediateTransactions $transactions;
    /** @var \ArrayObject<int, string> what the service logged */
    private \ArrayObject $logged;
    /** @var \ArrayObject<int, string> what the run log was given */
    private \ArrayObject $recorded;
    private PackageRepository $packages;
    private RunLog $runs;
    private Scripts $scripts;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->recorded = new \ArrayObject();
        $this->logged = new \ArrayObject();
    }

    public function testEachChangeToAnExtensionIsSavedInATransaction(): void
    {
        $service = $this->service();

        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $service->writeFile('notes', 'more.ocs', "fn more() { return 1 }\n");
        $service->deleteFile('notes', 'more.ocs');
        $service->saveSettings('notes', new SavePackageSettings(['colour' => 'red']));
        $service->setSetting('notes', 'colour', 'blue');
        $service->enable('notes', new EnablePackage([]));
        $service->failed('notes', 'it broke');
        $service->succeeded('notes');
        self::assertTrue($service->scheduleDue('notes', 'hourly', 3600, new \DateTimeImmutable('2026-12-19 12:00:00')));
        $service->disable('notes');
        $service->import(new PackageExport('notes', 'Notes', '1.0', ['main.ocs' => self::SCRIPT]), replace: true);
        $service->import(new PackageExport('copied', 'Copied', '1.0', ['main.ocs' => str_replace('"notes"', '"copied"', self::SCRIPT)]));
        $service->uninstall('copied');

        self::assertSame(0, $this->transactions->depth);
        self::assertGreaterThanOrEqual(13, $this->transactions->outermost);
    }

    public function testAConsoleRunRecordsWhatItDidInATransactionAndRunsInNone(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));

        $run = $service->run('notes', new RunFunction('hello'));

        self::assertTrue($run->ok);
        self::assertSame(['console: hello'], $this->recorded->getArrayCopy());
    }

    /**
     * PLAN 1144: a run that failed inside work the shop then refused (an order a failing price adjuster left
     * unpriced) is counted, and in the run log, though the work's transaction rolled back. Before, both were
     * written inside it and rolled back with it: the extension was never stopped, and its log showed nothing.
     */
    public function testAFailureIsCountedAndLoggedThoughTheWorkAroundItRollsBack(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $service->enable('notes', new EnablePackage([]));
        $loaded = array_values($service->loaded())[0] ?? null;
        self::assertNotNull($loaded);
        $runner = new ScriptRunner($this->scripts, $service, new NullLogger(), $this->transactions, new \Symfony\Component\Clock\NativeClock(), $this->runs);

        try {
            $this->transactions->run(function () use ($runner, $loaded): never {
                try {
                    $runner->run($loaded, 'fn_boom', []);
                } catch (HandlerFailed) {
                }

                throw new \DomainException('Some prices cannot be worked out right now.');
            });
        } catch (\DomainException) {
        }

        self::assertSame(1, $this->packages->find('notes')?->failures(), 'counted towards stopping it');
        self::assertSame(['fn boom'], $this->recorded->getArrayCopy(), 'in its run log');
    }

    /**
     * PLAN 1144: a handler that fails inside the extension's own test run (its tests run in a transaction rolled
     * back after each, design 69) belongs to the test's report: it neither counts towards stopping the live
     * extension, nor is in its run log, nor is logged as the live extension failing. Counted once the work around
     * it ended, it was counted after the test's rollback.
     */
    public function testAFailureInsideTheExtensionsOwnTestRunIsNotCountedNorLogged(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $service->enable('notes', new EnablePackage([]));
        $loaded = array_values($service->loaded())[0] ?? null;
        self::assertNotNull($loaded);
        $runner = new ScriptRunner($this->scripts, $service, new NullLogger(), $this->transactions, new \Symfony\Component\Clock\NativeClock(), $this->runs);
        $objects = self::createStub(ObjectStore::class);
        $objects->method('isolated')->willReturnCallback(static fn(\Closure $work): mixed => $work());
        $objects->method('intact')->willReturn(true);
        $this->logged->exchangeArray([]);

        $result = new RolledBackTests($objects)->forARun()(function () use ($runner, $loaded): TestResult {
            $this->transactions->run(function () use ($runner, $loaded): void {
                try {
                    $runner->run($loaded, 'fn_boom', []);
                } catch (HandlerFailed) {
                }
            });

            return new TestResult('places an order', false, 'Division by zero', null, [], [], []);
        }, 'places an order');

        self::assertFalse($result->ok, 'the test reports it');
        self::assertSame(0, $this->packages->find('notes')?->failures(), 'not counted towards stopping it');
        self::assertSame([], $this->recorded->getArrayCopy(), 'not in its live run log');
        self::assertSame([], array_filter($this->logged->getArrayCopy(), static fn(string $line): bool => str_contains($line, 'failed')), 'not logged as the live extension failing');

        // Outside the test run, the same failure counts again.
        try {
            $runner->run($loaded, 'fn_boom', []);
        } catch (HandlerFailed) {
        }
        self::assertSame(1, $this->packages->find('notes')?->failures());
    }

    /** PLAN 1144: the test's stores are rolled back as the database rolls back, so the test above can fail. */
    public function testWhatAStoreHeldComesBackWhenTheWorkThrows(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));

        try {
            $this->transactions->run(function (): never {
                $package = $this->packages->find('notes');
                self::assertNotNull($package);
                $package->failed('broke', new \DateTimeImmutable());
                $this->packages->save($package);

                throw new \DomainException('refused');
            });
        } catch (\DomainException) {
        }

        self::assertSame(0, $this->packages->find('notes')?->failures());
    }

    private function service(): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $transactions = $this->transactions;
        $packages = new class ($transactions) implements PackageRepository {
            use WrittenInTransactions;

            /** @var array<string, Package> */
            private array $packages = [];

            public function __construct(ImmediateTransactions $transactions)
            {
                $this->transactions = $transactions;
            }

            public function all(): array
            {
                return array_values($this->packages);
            }

            public function enabled(): array
            {
                return array_values(array_filter($this->packages, static fn(Package $package): bool => $package->state()->runs()));
            }

            public function find(string $slug): ?Package
            {
                return $this->packages[$slug] ?? null;
            }

            public function save(Package $package): void
            {
                $this->written('An extension');
                $this->packages[$package->slug()] = $package;
            }

            public function remove(Package $package): void
            {
                $this->written('An extension');
                unset($this->packages[$package->slug()]);
            }
        };
        $runs = new class ($transactions, $this->recorded) implements RunLog {
            use WrittenInTransactions;

            /** @param \ArrayObject<int, string> $recorded */
            public function __construct(ImmediateTransactions $transactions, private \ArrayObject $recorded)
            {
                $this->transactions = $transactions;
            }

            public function record(string $extension, string $what, string $outcome, ?string $message, array $used, \DateTimeImmutable $at): void
            {
                $this->written('A run');
                $this->recorded[] = $what;
            }

            public function recent(string $extension, int $limit = 50): array
            {
                return [];
            }

            public function forgetBefore(\DateTimeImmutable $before): void {}

            public function forgetMentioning(string $text): void {}

            public function forgetExtension(string $extension): void
            {
                $this->written('Runs');
            }
        };

        $this->packages = $packages;
        $this->runs = $runs;
        $this->scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());

        return new PackageService($packages, $this->scripts, new MockClock('2026-12-19 12:00:00'), new class ($this->logged) extends AbstractLogger {
            /** @param \ArrayObject<int, string> $logged */
            public function __construct(private readonly \ArrayObject $logged) {}

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logged[] = (string) $message;
            }
        }, $transactions, runs: $runs);
    }
}
