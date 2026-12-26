<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\WordPress\Extensions\AddOnTables;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Upgrades\SiteUpgrades;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\Extension\TestAddOn;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use PHPUnit\Framework\TestCase;

/** An add-on's own tables on the site's real database (design 84, PLAN 1302). */
final class AddOnTablesTest extends TestCase
{
    private const string PLUGIN = 'acme-rooms/acme-rooms.php';
    private const array STEPS = [
        1 => 'CREATE TABLE {rooms} (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL)',
        2 => 'ALTER TABLE {rooms} ADD floor INT NULL',
    ];

    private const string BROKEN = 'ALTER TABLE {rooms} DROP COLUMN nothing_of_the_name';

    /** @var array<mixed> */
    private array $hooks = [];
    private ?Registry $testAddOns = null;
    private ?Database $database = null;

    protected function setUp(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $this->testAddOns = TestAddOn::$registry;
        add_filter('option_active_plugins', static fn(mixed $active): array => [...(\is_array($active) ? $active : []), self::PLUGIN]);
        $this->forget();
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $this->forget();
        update_option(PluginLifecycle::VERSION_OPTION, SiteContext::now()->build);
        $wp_filter = $this->hooks;
        TestAddOn::$registry = $this->testAddOns;
    }

    public function testTheStepsRunOnceAndTheAddOnReadsAndWritesItsTables(): void
    {
        self::assertTrue($this->registers([1 => self::STEPS[1]]));
        self::assertSame(1, $this->database()->insert('rooms', ['name' => 'Синя']));

        self::assertTrue($this->registers(self::STEPS), 'a new step runs, the ones before it do not');
        self::assertTrue($this->registers(self::STEPS));
        self::assertSame(1, $this->database()->execute('UPDATE {rooms} SET floor = ? WHERE name IN (?)', [2, ['Синя', 'Red']]));
        self::assertEquals([['id' => 1, 'name' => 'Синя', 'floor' => 2]], $this->database()->rows('SELECT * FROM {rooms} WHERE id = :id FOR UPDATE', ['id' => 1]));
        self::assertSame(2, AddOnTables::stepsDone(get_option(AddOnTables::OPTION), 'rooms'));
        self::assertSame([], $this->tables()->failures());
    }

    public function testAFailedStepLeavesOnlyItsAddOnOutUntilItIsAskedForAgain(): void
    {
        $this->expectErrorLog();
        $broken = [1 => self::STEPS[1], 2 => self::BROKEN];
        self::assertFalse($this->registers($broken), 'all it registers is left out');
        self::assertArrayHasKey('rooms', $this->tables()->failures());
        self::assertFalse($this->registers($broken), 'and stays out');
        self::assertFalse($this->isIn(new Kernel(SiteContext::now())), 'the same callback, in another container of the process, too');

        self::assertTrue($this->registers(self::STEPS), 'a corrected step runs at once');
        self::assertSame([], $this->tables()->failures());
    }

    public function testAnUpgradeOfTheShopBringsTheTablesUpAndDoesNotFailWithThem(): void
    {
        $this->expectErrorLog();
        update_option(PluginLifecycle::VERSION_OPTION, '1.0.0');
        self::assertFalse($this->registers(self::STEPS), 'the shop\'s own tables come first');
        self::assertSame(0, AddOnTables::stepsDone(get_option(AddOnTables::OPTION), 'rooms'));

        $outcome = new SiteUpgrades(SiteContext::now())->upgradeHere(new Kernel(SiteContext::now()));

        self::assertTrue($outcome->isUpgraded());
        self::assertSame([], $outcome->addOnsLeftOut);
        self::assertSame(2, AddOnTables::stepsDone(get_option(AddOnTables::OPTION), 'rooms'));

        $this->hook(self::STEPS + [3 => self::BROKEN]);
        $outcome = new SiteUpgrades(SiteContext::now())->upgradeHere(new Kernel(SiteContext::now()), force: true);

        self::assertTrue($outcome->isUpToDate());
        self::assertSame(['rooms'], array_keys($outcome->addOnsLeftOut));
        self::assertFalse(get_option(PluginLifecycle::UPGRADE_FAILED_OPTION));
    }

    public function testNoTableChangesInTheMiddleOfAChangeOfTheShops(): void
    {
        $kernel = new Kernel(SiteContext::now());
        $transactions = $kernel->container()->get(Transactions::class);
        self::assertInstanceOf(Transactions::class, $transactions);

        self::assertFalse($transactions->run(fn(): bool => $this->registers(self::STEPS, $kernel)));
        self::assertTrue($this->registers(self::STEPS));
    }

    public function testWhatTheAddOnSavesGoesWithTheShopsChangeOrNotAtAll(): void
    {
        $registry = null;
        self::assertTrue($this->registers(self::STEPS, null, static function (Registry $given) use (&$registry): void {
            $registry = $given;
        }));
        self::assertInstanceOf(Registry::class, $registry);
        $database = $this->database();
        update_option('acme_rooms_note', 'before');
        try {
            $registry->transactions()->run(static function () use ($database): void {
                $database->insert('rooms', ['name' => 'Lost']);
                update_option('acme_rooms_note', 'lost');

                throw new \DomainException('Refused.');
            });
        } catch (\DomainException) {
        }
        self::assertSame([], $database->rows('SELECT * FROM {rooms}'));
        self::assertSame('before', get_option('acme_rooms_note'), 'what WordPress wrote on the same connection went too');

        // And a change of the shop's around it: the inner work joins it.
        try {
            $registry->transactions()->run(static function () use ($registry, $database): void {
                $registry->transactions()->run(static fn(): int => $database->insert('rooms', ['name' => 'Inner']));
                self::assertCount(1, $database->rows('SELECT * FROM {rooms}'));

                throw new \DomainException('Refused.');
            });
        } catch (\DomainException) {
        }
        self::assertSame([], $database->rows('SELECT * FROM {rooms}'));
        self::assertSame('kept', $registry->transactions()->run(static function () use ($database): string {
            $database->insert('rooms', ['name' => 'Kept']);

            return 'kept';
        }));
        self::assertCount(1, $database->rows('SELECT * FROM {rooms}'));

        $heard = [];
        $registry->transactions()->run(static function () use ($registry, &$heard): void {
            try {
                $registry->transactions()->run(static function () use ($registry, &$heard): void {
                    $registry->transactions()->onceSaved(static function () use (&$heard): void {
                        $heard[] = 'saved';
                    });
                    $registry->transactions()->afterwards(static function () use (&$heard): void {
                        $heard[] = 'ended';
                    });

                    throw new \DomainException('Undone on purpose.');
                });
            } catch (\DomainException) {
            }
            $registry->transactions()->onceSaved(static function () use (&$heard): void {
                $heard[] = 'outer saved';
            });
            self::assertSame([], $heard);
        });
        self::assertSame(['outer saved', 'ended'], $heard);
        delete_option('acme_rooms_note');
    }

    public function testASecondAddOnWithTheNameIsLeftOutAndSoIsAnotherPluginsOnKeptTables(): void
    {
        $this->expectErrorLog();
        self::assertTrue($this->registers(self::STEPS));
        add_filter('option_active_plugins', static fn(mixed $active): array => [...(\is_array($active) ? $active : []), 'other/other.php']);
        $other = static function (Registry $registry): void {
            $registry->tables(new Tables('rooms', WP_PLUGIN_DIR . '/other/other.php', [1 => 'CREATE TABLE {rooms} (id BIGINT)']));
            $registry->keepsNoPersonalData();
            $registry->shippingMethod(new TestShipMethod());
        };
        $second = false;
        $both = static function (Registry $registry) use ($other, &$second): void {
            $other($registry);
            $second = true;
        };
        $this->hook(self::STEPS);
        add_action(WordPressExtensions::ACTION, $both, 20);
        self::assertTrue($this->isIn(new Kernel(SiteContext::now())), 'the first is in');
        self::assertFalse($second, 'the second of the name is not');

        // The first is off: its tables are still its own.
        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, $both);
        self::assertFalse($this->isIn(new Kernel(SiteContext::now())));
        self::assertSame(2, AddOnTables::stepsDone(get_option(AddOnTables::OPTION), 'rooms'), 'the first\'s tables are as they were');
    }

    public function testADeletedPluginsTablesGoOnlyWhenTheShopsDataIsToGo(): void
    {
        self::assertTrue($this->registers(self::STEPS));
        $table = $this->database()->table('rooms');
        self::assertSame(DatabaseConfig::fromWordPress()->tablePrefix . 'addon_rooms_rooms', $table);

        $this->tables()->pluginDeleted(self::PLUGIN);
        self::assertTrue($this->exists($table), 'kept for its return');

        $settings = SiteWiring::get(SettingsRepository::class);
        $before = $settings->load();
        try {
            $settings->save(new StoreSettings($before->currency, $before->fewerDecimals, $before->weightUnit, $before->dimensionUnit, removeDataOnUninstall: true));
            $this->tables()->pluginDeleted('other/other.php');
            self::assertTrue($this->exists($table));
            $this->tables()->pluginDeleted(self::PLUGIN);
            self::assertFalse($this->exists($table));
            self::assertFalse(AddOnTables::hasTablesOf(get_option(AddOnTables::OPTION), self::PLUGIN));
        } finally {
            $settings->save($before);
        }
    }

    private function exists(string $table): bool
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb->get_var((string) $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    /**
     * Whether the add-on is in, as the next request would find it: its shipping method, registered after its tables.
     *
     * @param array<int, string> $steps
     * @param (\Closure(Registry): void)|null $also
     */
    private function registers(array $steps, ?Kernel $kernel = null, ?\Closure $also = null): bool
    {
        $this->database = null;
        $this->hook($steps, $also);

        return $this->isIn($kernel ?? new Kernel(SiteContext::now()));
    }

    private function isIn(Kernel $kernel): bool
    {
        $extensions = $kernel->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $extensions);

        return \in_array(TestShipMethod::ID, array_map(static fn($method): string => $method->id(), $extensions->shippingMethods()), true);
    }

    /**
     * @param array<int, string> $steps
     * @param (\Closure(Registry): void)|null $also
     */
    private function hook(array $steps, ?\Closure $also = null): void
    {
        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, function (Registry $registry) use ($steps, $also): void {
            $registry->keepsNoPersonalData();
            $registry->shippingMethod(new TestShipMethod());
            $this->database = $registry->tables(new Tables('rooms', WP_PLUGIN_DIR . '/' . self::PLUGIN, $steps));
            if ($also !== null) {
                $also($registry);
            }
        });
    }

    private function database(): Database
    {
        self::assertNotNull($this->database);

        return $this->database;
    }

    private function tables(): AddOnTables
    {
        $tables = new Kernel(SiteContext::now())->container()->get(AddOnTables::class);
        self::assertInstanceOf(AddOnTables::class, $tables);

        return $tables;
    }

    private function forget(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query('DROP TABLE IF EXISTS ' . DatabaseConfig::fromWordPress()->tablePrefix . 'addon_rooms_rooms');
        // Its own alone: OrillaCart Extensions has tables on the site too.
        $kept = get_option(AddOnTables::OPTION);
        update_option(AddOnTables::OPTION, array_diff_key(\is_array($kept) ? $kept : [], ['rooms' => true]), true);
        delete_option('acme_rooms_note');
    }
}
