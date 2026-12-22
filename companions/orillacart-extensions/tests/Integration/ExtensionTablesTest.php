<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\WordPress\Extensions\AddedRoute;
use OrillaCart\Platform\WordPress\Extensions\AddOnTables;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Integration\AddOnTablesAgain;
use OrillaCart\Tests\Integration\SiteContext;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;
use PHPUnit\Framework\TestCase;

/**
 * The extensions' tables on a site that has none yet (PLAN 1314): the shop goes on without extensions until its own
 * tables are done, and the request that upgrades the shop makes them. The tables dropped here are put back with their rows after the
 * class (KeptDatabase).
 */
final class ExtensionTablesTest extends TestCase
{
    protected function setUp(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $kept = get_option(AddOnTables::OPTION);
        update_option(AddOnTables::OPTION, array_diff_key(\is_array($kept) ? $kept : [], [ExtensionTables::NAME => true]), true);
        // The tables that name another go first.
        foreach (['package_files', 'package_versions', 'packages', 'extension_runs', 'extension_recordings'] as $table) {
            $wpdb->query('DROP TABLE IF EXISTS ' . self::table($table));
        }
        update_option(PluginLifecycle::VERSION_OPTION, '1.0.0');
    }

    protected function tearDown(): void
    {
        update_option(PluginLifecycle::VERSION_OPTION, SiteContext::now()->build);
        AddOnTablesAgain::make();
    }

    public function testBeforeTheShopsOwnTablesThePluginIsLeftOutAndTheShopGoesOn(): void
    {
        $container = new Kernel(SiteContext::now())->container();
        $shop = $container->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $shop);

        $shop->collected();
        self::assertSame([], array_filter($shop->routes(), static fn(AddedRoute $route): bool => str_contains($route->definition->path, '/extensions')), 'none of its routes');
        self::assertNotSame([], $shop->paymentGateways(), 'what others registered works');
    }

    public function testTheRequestThatUpgradesTheShopMakesThem(): void
    {
        $container = new Kernel(SiteContext::now())->container();
        $lifecycle = $container->get(PluginLifecycle::class);
        self::assertInstanceOf(PluginLifecycle::class, $lifecycle);
        $shop = $container->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $shop);

        $lifecycle->upgradeIfNeeded();
        // As the same request does next, on wp_loaded.
        $shop->collected();

        self::assertSame(\count(ExtensionTables::STEPS), AddOnTables::stepsDone(get_option(AddOnTables::OPTION), ExtensionTables::NAME));
        self::assertSame(self::table('packages'), $this->found(self::table('packages')));
        $packages = OnTheSite::get(PackageService::class);
        self::assertSame([], $packages->all());
    }

    private static function table(string $name): string
    {
        return DatabaseConfig::fromWordPress()->tablePrefix . 'addon_' . ExtensionTables::NAME . '_' . $name;
    }

    private function found(string $table): ?string
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb->get_var((string) $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    }
}
