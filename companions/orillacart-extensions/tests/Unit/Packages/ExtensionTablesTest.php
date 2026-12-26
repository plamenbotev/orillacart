<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\TablesNotReady;
use OrillaCartExtensions\Platform\Services;
use PHPUnit\Framework\TestCase;

/** The plugin's tables are asked of the shop before anything else, and while they are not ready it is left out (PLAN 1314). */
final class ExtensionTablesTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        // The container's file does nothing where WordPress is not.
        \defined('ABSPATH') || \define('ABSPATH', \dirname(__DIR__, 5) . '/');
    }

    public function testTheTablesAreGivenInTheNameOfTheExtensionsPluginAndFitTheShopsRules(): void
    {
        $given = [];
        $database = self::createStub(Database::class);
        $registry = self::createStub(Registry::class);
        $registry->method('tables')->willReturnCallback(static function (Tables $tables) use (&$given, $database): Database {
            $given[] = $tables;

            return $database;
        });

        self::assertSame(Services::on($registry), Services::on($registry));

        self::assertCount(1, $given, 'one set of services for a shop');
        self::assertSame(['packages', 'package_files', 'package_versions', 'extension_runs', 'extension_recordings', 'extension_failures', 'extension_kept'], $given[0]->names());
        self::assertSame(\dirname(__DIR__, 3) . '/orillacart-extensions.php', $given[0]->file);
    }

    public function testWithTheTablesNotReadyNothingIsMadeAndTheShopIsTold(): void
    {
        $registry = self::createStub(Registry::class);
        $registry->method('tables')->willThrowException(new TablesNotReady('step 1 failed'));

        $this->expectException(TablesNotReady::class);
        Services::on($registry);
    }
}
