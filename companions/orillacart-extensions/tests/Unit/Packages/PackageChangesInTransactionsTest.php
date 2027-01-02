<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\SavedSettings;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\InstallPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageExport;
use OrillaCartExtensions\Packages\Application\Dto\RunFunction;
use OrillaCartExtensions\Packages\Application\Dto\SavePackageSettings;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\RolledBackTests;
use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Dto\TestResult;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\TestWith;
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
        extension "notes" { name: "Notes", needs: { cart: read, customers: read } }
        on person_erased nothing
        settings { colour: text { label: "Colour" } }
        fn hello() { return "hello" }
        fn boom() { return 1 / 0 }
        OCS;

    private ImmediateTransactions $transactions;
    /** @var \ArrayObject<int, string> what the service logged */
    private \ArrayObject $logged;
    /** @var \ArrayObject<int, string> what the run log was given */
    private \ArrayObject $recorded;
    /** @var \ArrayObject<int, string> whose settings the shop was told to forget */
    private \ArrayObject $forgotten;
    private PackageRepository $packages;
    private RunLog $runs;
    private InMemoryFailures $failures;
    private Scripts $scripts;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->recorded = new \ArrayObject();
        $this->logged = new \ArrayObject();
        $this->forgotten = new \ArrayObject();
    }

    public function testEachChangeToAnExtensionIsSavedInATransaction(): void
    {
        $service = $this->service();

        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $service->writeFile('notes', 'more.ocs', "fn more() { return 1 }\n");
        $service->deleteFile('notes', 'more.ocs');
        $service->saveSettings('notes', new SavePackageSettings(['colour' => 'red']));
        $service->setSetting('notes', 'colour', 'blue');
        $service->enable('notes', new EnablePackage($service->package('notes')->filesDigest ?? '', ['cart:read', 'customers:read']));
        $service->failed('notes', 'fn boom', 'it broke');
        self::assertTrue($service->scheduleDue('notes', 'hourly', 3600, new \DateTimeImmutable('2026-12-19 12:00:00')));
        $service->disable('notes');
        $service->import(new PackageExport('notes', 'Notes', '1.0', ['main.ocs' => self::SCRIPT]), replace: true);
        $service->import(new PackageExport('copied', 'Copied', '1.0', ['main.ocs' => str_replace('"notes"', '"copied"', self::SCRIPT)]));
        $service->uninstall('copied');

        self::assertSame(0, $this->transactions->depth);
        self::assertGreaterThanOrEqual(12, $this->transactions->outermost);
    }

    public function testAYesIsForTheFilesShownAndNoOthers(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $shown = $service->package('notes')->filesDigest ?? '';
        $yes = new EnablePackage($shown, ['cart:read', 'customers:read']);
        self::assertStringContainsString($shown, $service->enableSummary('notes', $yes, false) ?? '');
        $service->writeFile('notes', 'more.ocs', "fn more() { return 1 }\n");

        foreach ([fn() => $service->enable('notes', $yes), fn() => $service->enableSummary('notes', $yes, false)] as $asked) {
            try {
                $asked();
                self::fail('Files nobody was shown were enabled.');
            } catch (PackageRuleViolation $e) {
                self::assertSame([409, 'orillacart_extension_files_changed'], [$e->status, $e->errorCode]);
            }
        }
        self::assertSame('draft', $service->package('notes')->state);
        $service->deleteFile('notes', 'more.ocs');
        self::assertSame('enabled', $service->enable('notes', $yes)->state, 'the same files again');
    }

    public function testAYesNamesNoPermissionTheFilesDoNotAskFor(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $more = new EnablePackage($service->package('notes')->filesDigest ?? '', ['cart:read', 'customers:read', 'prices:change']);

        foreach ([fn() => $service->enable('notes', $more), fn() => $service->enableSummary('notes', $more, false)] as $asked) {
            try {
                $asked();
                self::fail('More was granted than the files declare.');
            } catch (PackageRuleViolation $e) {
                self::assertSame('orillacart_extension_permissions_not_declared', $e->errorCode);
            }
        }
        self::assertSame(['draft', []], [$service->package('notes')->state, $service->package('notes')->granted]);
    }

    /** A file written after the files were checked, before they are enabled. */
    public function testFilesChangedWhileTheyAreCheckedAreNotEnabled(): void
    {
        $at = new \DateTimeImmutable('2026-12-19 12:00:00');
        [$shown, $now] = [new Package('notes', 'Notes', $at), new Package('notes', 'Notes', $at)];
        $shown->write('main.ocs', self::SCRIPT, $at);
        $now->write('main.ocs', self::SCRIPT . "// more\n", $at);
        $packages = $this->createMock(PackageRepository::class);
        $packages->method('find')->willReturn($shown);
        $packages->method('locked')->willReturn($now);
        $packages->expects(self::never())->method('save');
        $catalog = HostCatalog::of(new Builtins()->functions());
        $service = new PackageService($packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock($at), new NullLogger(), $this->transactions);

        $this->expectExceptionMessage('changed since they were shown');
        $service->enable('notes', new EnablePackage($shown->filesDigest(), ['cart:read', 'customers:read']));
    }

    /** What the shop saved for an extension's payment methods and couriers goes with it, and is not another's files' to read. */
    public function testTheShopForgetsTheSettingsOfWhatIsReplacedOrRemoved(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $files = new PackageExport('notes', 'Notes', '1.0', ['main.ocs' => self::SCRIPT]);

        $service->import($files, replace: true, keepSecrets: true);
        self::assertSame([], $this->forgotten->getArrayCopy(), 'its own new version');
        $service->import($files, replace: true);
        self::assertSame(['orillacart-extensions:notes'], $this->forgotten->getArrayCopy());
        $service->uninstall('notes');
        self::assertCount(2, $this->forgotten);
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
     * written inside it and rolled back with it: nobody was told, and its log showed nothing.
     */
    public function testAFailureIsCountedAndLoggedThoughTheWorkAroundItRollsBack(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $service->enable('notes', new EnablePackage($service->package('notes')->filesDigest ?? '', ['cart:read', 'customers:read']));
        $loaded = array_values($service->loaded())[0] ?? null;
        self::assertNotNull($loaded);
        $runner = new ScriptRunner($this->scripts, $service, new NullLogger(), $this->transactions, new \Symfony\Component\Clock\NativeClock(), $this->runs);

        try {
            $this->transactions->run(function () use ($runner, $loaded): never {
                try {
                    $runner->run($loaded, 'fn_boom', [], static fn(mixed $answer): mixed => $answer);
                } catch (HandlerFailed) {
                }

                throw new \DomainException('Some prices cannot be worked out right now.');
            });
        } catch (\DomainException) {
        }

        self::assertSame(['fn boom'], $this->failed(), 'among what failed');
        self::assertSame(['fn boom'], $this->recorded->getArrayCopy(), 'in its run log');
    }

    /**
     * PLAN 1144: a handler that fails inside the extension's own test run (its tests run in a transaction rolled
     * back after each, design 69) belongs to the test's report: it is neither among what failed of the live
     * extension, nor is in its run log, nor is logged as the live extension failing. Counted once the work around
     * it ended, it was counted after the test's rollback.
     */
    public function testAFailureInsideTheExtensionsOwnTestRunIsNotCountedNorLogged(): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT]));
        $service->enable('notes', new EnablePackage($service->package('notes')->filesDigest ?? '', ['cart:read', 'customers:read']));
        $loaded = array_values($service->loaded())[0] ?? null;
        self::assertNotNull($loaded);
        $runner = new ScriptRunner($this->scripts, $service, new NullLogger(), $this->transactions, new \Symfony\Component\Clock\NativeClock(), $this->runs);
        $this->logged->exchangeArray([]);

        $result = new RolledBackTests($this->transactions)->forARun()(function () use ($runner, $loaded): TestResult {
            $this->transactions->run(function () use ($runner, $loaded): void {
                try {
                    $runner->run($loaded, 'fn_boom', [], static fn(mixed $answer): mixed => $answer);
                } catch (HandlerFailed) {
                }
            });

            return new TestResult('places an order', false, 'Division by zero', null, [], [], []);
        }, 'places an order');

        self::assertFalse($result->ok, 'the test reports it');
        self::assertSame([], $this->failed(), 'the live extension did not fail');
        self::assertSame([], $this->recorded->getArrayCopy(), 'not in its live run log');
        self::assertSame([], array_filter($this->logged->getArrayCopy(), static fn(string $line): bool => str_contains($line, 'failed')), 'not logged as the live extension failing');

        // Outside the test run, the same failure counts again.
        try {
            $runner->run($loaded, 'fn_boom', [], static fn(mixed $answer): mixed => $answer);
        } catch (HandlerFailed) {
        }
        self::assertSame(['fn boom'], $this->failed());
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
                $package->rename('Other');
                $this->packages->save($package);

                throw new \DomainException('refused');
            });
        } catch (\DomainException) {
        }

        self::assertSame('Notes', $this->packages->find('notes')?->name());
    }

    /**
     * One that no longer compiles is said to have failed, once in its log, and named where it has a say in what may be
     * ordered: its rule is not there to refuse a cart, and the shop must not take its silence for a yes.
     */
    #[TestWith(['', false])]
    #[TestWith(['cart_rule "age" { fn check(basket) { return [] } }', true])]
    #[TestWith(['checkout_field "born" { label: "Born", fn check(answer, context) { return null } }', true])]
    #[TestWith(['checkout_field "note" { label: "Note" }', false])]
    public function testAnEnabledExtensionThatNoLongerCompilesIsMissedWhereItChecksOrders(string $declares, bool $missed): void
    {
        $service = $this->service();
        $service->install(new InstallPackage('notes', 'Notes', ['main.ocs' => self::SCRIPT . "\nfn size() { return json.text([1]) }\n" . $declares]));
        $service->enable('notes', new EnablePackage($service->package('notes')->filesDigest ?? '', ['cart:read', 'customers:read']));
        // The shop's next version, whose scripts have no json.text(), with none of the programs made before it.
        $none = HostCatalog::of([]);
        $programs = new class implements ScriptStore {
            public function site(): string
            {
                return '2';
            }

            public function load(string $key): ?array
            {
                return null;
            }

            public function put(string $key, array $program): void {}
        };
        $later = new PackageService($this->packages, new Scripts(new Compiler($none), $none, $programs), new MockClock('2026-12-19 12:00:00'), new NullLogger(), $this->transactions, runs: $this->runs, failures: $this->failures);

        $running = $later->start();
        $later->start();
        self::assertSame([[], $missed ? ['notes'] : []], [$running->loaded, $running->missed]);
        self::assertSame([[FailedFunction::START], [FailedFunction::START]], [$this->failed(), $this->recorded->getArrayCopy()]);

        $service->disable('notes');
        self::assertSame([], $later->start()->missed, 'switched off by a manager, it is not missed');
    }

    /** @return list<string> the functions of it that failed */
    private function failed(): array
    {
        return array_map(static fn(FailedFunction $one): string => $one->what, $this->failures->since(new \DateTimeImmutable('@0')));
    }

    private function service(): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $transactions = $this->transactions;
        $packages = new InMemoryPackageRepository($transactions);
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

            public function forgetWords(): void {}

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
        }, $transactions, runs: $runs, failures: $this->failures = new InMemoryFailures($transactions), settingRules: PlainSettingRules::make(), savedSettings: new class ($this->forgotten) implements SavedSettings {
            /** @param \ArrayObject<int, string> $forgotten */
            public function __construct(private readonly \ArrayObject $forgotten) {}

            public function forget(string $holder): void
            {
                $this->forgotten[] = $holder;
            }
        });
    }
}
