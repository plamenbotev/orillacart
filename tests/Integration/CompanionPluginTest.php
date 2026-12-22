<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\CompanionRefused;
use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Companion\Refusal;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\Twig\TwigFactory;
use OrillaCart\Platform\WordPress\Admin\AdminScripts;
use OrillaCart\Platform\WordPress\CompanionPlugins;
use OrillaCart\Settings\Application\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * A companion plugin (design 81) on a real site: the example in tests/Fixtures/Companions adds a service, a route,
 * a table, a screen and a template the way the extensions companion adds its own. It is handed to the core here: on a
 * site only OrillaCart's own are loaded (ActiveCompanionsTest).
 */
final class CompanionPluginTest extends TestCase
{
    private const string MIGRATION = 'CompanionExample\Migrations\Version20261222000000';

    protected function tearDown(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}orillacart_companion_example_notes");
        $wpdb->delete($wpdb->prefix . 'orillacart_migrations', ['version' => self::MIGRATION]);
    }

    public function testItsMigrationsMakeItsTablesAfterTheCoresAndItsServicesWorkInThem(): void
    {
        $container = new Kernel(self::context())->container();
        $migrator = $container->get(DatabaseMigrator::class);
        self::assertInstanceOf(DatabaseMigrator::class, $migrator);

        self::assertSame([self::MIGRATION], $migrator->pending(), 'the core\'s ran already; the companion\'s is new');
        $migrator->migrate();
        self::assertSame([], $migrator->pending());

        $notes = $container->get('CompanionExample\Notes\Application\ExampleNotes');
        self::assertIsObject($notes);
        self::assertTrue(method_exists($notes, 'add') && method_exists($notes, 'count'));
        $notes->add('A note');
        self::assertSame(1, $notes->count(), 'in its own table, through the core\'s transactions');
    }

    public function testItsTemplatesAndItsScreensScriptComeFromItsOwnFolder(): void
    {
        $twig = new TwigFactory(self::context())->create();
        self::assertStringContainsString('Hello from the example companion, Ada.', $twig->render('companion-example/hello.html.twig', ['name' => 'Ada']));

        $settings = new Kernel(self::context())->container()->get(SettingsService::class);
        self::assertInstanceOf(SettingsService::class, $settings);
        new AdminScripts(self::context(), $settings)->enqueue('companion-example');
        $script = wp_scripts()->registered['orillacart-companion-example'] ?? null;
        self::assertNotNull($script);
        self::assertIsString($script->src);
        self::assertStringEndsWith('/tests/Fixtures/Companions/example/build/admin/companion-example.js', $script->src);
        self::assertSame('example', $script->ver, 'with the version its build gave');
        wp_dequeue_script('orillacart-companion-example');
        wp_deregister_script('orillacart-companion-example');
    }

    public function testTheCoreWaitsToUpdateItselfToAVersionItsCompanionsDoNotRunOn(): void
    {
        $plugins = new CompanionPlugins(self::context());
        $core = plugin_basename(\dirname(__DIR__, 2) . '/orillacart.php');

        self::assertFalse($plugins->autoUpdate(true, (object) ['plugin' => $core, 'new_version' => '2.1.0']), 'the companion runs on 2.0.x');
        self::assertTrue($plugins->autoUpdate(true, (object) ['plugin' => $core, 'new_version' => '2.0.9']), 'a fix of the same series');
        self::assertNull($plugins->autoUpdate(null, (object) ['plugin' => $core, 'new_version' => '2.0.9']), 'WordPress\'s own choice stands');
        self::assertTrue($plugins->autoUpdate(true, (object) ['plugin' => 'akismet/akismet.php', 'new_version' => '9.0']), 'other plugins are not the core\'s to hold');
        self::assertSame(['example'], $plugins->waitingFor('3.0.0'));
    }

    public function testTheAdminIsToldThatAnotherCompanysPluginDoesNotJoinTheCore(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        // Copies: the hooks are objects, changed in place.
        $before = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $user = get_current_user_id();
        $refused = new CompanionRefused('acme', Refusal::NotOurs, 'not ours');
        try {
            $admin = get_users(['role' => 'administrator', 'number' => 1])[0] ?? null;
            self::assertInstanceOf(\WP_User::class, $admin);
            wp_set_current_user($admin->ID);
            remove_all_actions('admin_notices');
            new CompanionPlugins(new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION, Companions::load([], ORILLACART_VERSION, [$refused])))->register();
            ob_start();
            do_action('admin_notices');
            $shown = (string) ob_get_clean();
        } finally {
            $wp_filter = $before;
            wp_set_current_user($user);
        }

        self::assertStringContainsString('What the plugin &quot;acme&quot; adds to the shop is off', $shown);
        self::assertStringContainsString('add-on API', $shown);
    }

    private static function context(): PluginContext
    {
        $example = Companion::of(\dirname(__DIR__) . '/Fixtures/Companions/example/orillacart-example.php');
        self::assertNotNull($example);

        return new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION, Companions::load([$example], ORILLACART_VERSION));
    }
}
