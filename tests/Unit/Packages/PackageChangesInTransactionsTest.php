<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Packages\Application\Dto\EnablePackage;
use OrillaCart\Packages\Application\Dto\InstallPackage;
use OrillaCart\Packages\Application\Dto\PackageExport;
use OrillaCart\Packages\Application\Dto\RunFunction;
use OrillaCart\Packages\Application\Dto\SavePackageSettings;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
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
        OCS;

    private ImmediateTransactions $transactions;
    /** @var \ArrayObject<int, string> what the run log was given */
    private \ArrayObject $recorded;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->recorded = new \ArrayObject();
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

    private function service(): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $transactions = $this->transactions;
        $packages = new class ($transactions) implements PackageRepository {
            /** @var array<string, Package> */
            private array $packages = [];

            public function __construct(private readonly ImmediateTransactions $transactions) {}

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
                $this->transactions->written('An extension');
                $this->packages[$package->slug()] = $package;
            }

            public function remove(Package $package): void
            {
                $this->transactions->written('An extension');
                unset($this->packages[$package->slug()]);
            }
        };
        $runs = new class ($transactions, $this->recorded) implements RunLog {
            /** @param \ArrayObject<int, string> $recorded */
            public function __construct(private readonly ImmediateTransactions $transactions, private readonly \ArrayObject $recorded) {}

            public function record(string $extension, string $what, string $outcome, ?string $message, array $used, \DateTimeImmutable $at): void
            {
                $this->transactions->written('A run');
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
                $this->transactions->written('Runs');
            }
        };

        return new PackageService($packages, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new MockClock('2026-12-19 12:00:00'), new NullLogger(), $transactions, runs: $runs);
    }
}
