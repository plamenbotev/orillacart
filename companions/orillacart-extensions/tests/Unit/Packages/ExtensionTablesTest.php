<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Registry;
use OrillaCart\Packages\Application\Dto\ListedExtension;
use OrillaCart\Packages\Application\RunningExtensions;
use OrillaCart\Packages\Domain\ExtensionsNotReady;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Packages\Infrastructure\Database\DatabasePackageRepository;
use OrillaCart\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCart\Platform\OwnPlugin;
use OrillaCart\Platform\WordPress\Extensions\TablesNotReady;
use OrillaCart\Shared\Extension\InstalledExtensions;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** The shop goes on without extensions while their tables are not ready (PLAN 1314). */
final class ExtensionTablesTest extends TestCase
{
    private ?TablesNotReady $notReady = null;
    /** @var list<Tables> */
    private array $given = [];

    public function testTheTablesAreGivenInTheNameOfTheExtensionsPluginAndFitTheShopsRules(): void
    {
        $tables = $this->tables();

        self::assertFalse($tables->areOut(), 'nothing is known before the shop asks');
        $tables->database();

        self::assertFalse($tables->areOut());
        self::assertSame(['packages', 'package_files', 'package_versions', 'extension_runs', 'extension_recordings'], $this->given[0]->names());
        self::assertSame(\dirname(__DIR__, 3) . '/orillacart-extensions.php', $this->given[0]->file);
    }

    public function testWithTheTablesNotReadyThereIsNoExtensionNotEvenOneTheKeptListNames(): void
    {
        $this->notReady = new TablesNotReady('step 1 failed');
        $running = self::createStub(RunningExtensions::class);
        $running->method('listed')->willReturnCallback(fn(): ?array => $this->given === [] ? null : [new ListedExtension('notes', 'Notes', PackageState::Enabled, str_repeat('a', 64))]);
        $tables = $this->tables();
        $packages = new DatabasePackageRepository($tables, new NullLogger(), $running);

        self::assertSame([], $packages->listed(), 'the shop is asked first');
        self::assertTrue($tables->areOut());
        self::assertSame([], $packages->listed());

        // Not "there is none", which would take every extension's files off the web.
        $this->expectException(ExtensionsNotReady::class);
        $packages->all();
    }

    /** The tables in a shop that takes them the first time anything registered is asked for. */
    private function tables(): ExtensionTables
    {
        $registry = self::createStub(Registry::class);
        $registry->method('tables')->willReturnCallback(function (Tables $tables): Database {
            $this->given[] = $tables;

            return $this->notReady === null ? self::createStub(Database::class) : throw $this->notReady;
        });
        $shop = self::createStub(InstalledExtensions::class);
        $root = \dirname(__DIR__, 5);
        $tables = new ExtensionTables($shop, $registry, new OwnPlugin());
        $shop->method('stores')->willReturnCallback(static function () use ($tables, $registry): array {
            try {
                $tables->register($registry);
            } catch (TablesNotReady) {
                // As the shop's registry: the one that asked is left out.
            }

            return [];
        });

        return $tables;
    }
}
