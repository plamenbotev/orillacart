<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\KernelSite;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Extensions\AddOnDatabase;
use OrillaCart\Platform\WordPress\Extensions\TableNames;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Http\RouteRegistrant;
use OrillaCartExtensions\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Services;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/** This plugin's services on a shop without WordPress: for the docs' generators and the tests that read what it declares. */
final class OwnServices
{
    private static ?ContainerBuilder $services = null;

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T one that asks nothing of a site to be made
     */
    public static function get(string $class): object
    {
        $service = self::services()->get($class);

        return $service instanceof $class ? $service : throw new \LogicException($class . ' is no service of the plugin\'s.');
    }

    /** Puts its own routes on a registry: each is made only when it is called. */
    public static function routes(Registry $registry): void
    {
        self::get(RouteRegistrant::class)->register($registry);
        $registry->keepsNoPersonalData();
    }

    private static function services(): ContainerBuilder
    {
        if (self::$services !== null) {
            return self::$services;
        }
        // The shop's services are built on the database's settings; nothing here connects.
        foreach (['DB_NAME' => 'docs', 'DB_USER' => 'docs', 'DB_PASSWORD' => '', 'DB_HOST' => 'localhost'] as $constant => $value) {
            \defined($constant) || \define($constant, $value);
        }
        $root = \dirname(__DIR__, 4);
        if (!class_exists(\wpdb::class, false)) {
            require $root . '/tests/Fixtures/Database/wpdb.php';
        }
        $GLOBALS['wpdb'] = new \wpdb('docs', '', 'docs', 'localhost');
        $shop = Kernel::buildContainer($root);
        $shop->compile();
        $shop->set(PluginContext::class, new PluginContext($root . '/orillacart.php', 'docs'));
        // The site the fixture's wpdb is on.
        $shop->set(KernelSite::class, new KernelSite(3));
        $services = Services::build($plugin = new OwnPlugin());
        $services->set(Registry::class, $shop->get(WordPressExtensions::class));
        $services->set(Database::class, new AddOnDatabase(static fn(): never => throw new \LogicException('There is no database here.'), new ImmediateTransactions(), TableNames::of(new Tables(ExtensionTables::NAME, $plugin->file, ExtensionTables::STEPS), 'docs_')));

        return self::$services = $services;
    }
}
