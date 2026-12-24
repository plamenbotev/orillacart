<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\AbstractAsset;
use Doctrine\DBAL\Types\BigIntType;
use Doctrine\DBAL\Types\BooleanType;
use Doctrine\DBAL\Types\DateImmutableType;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\DateTimeType;
use Doctrine\DBAL\Types\DateType;
use Doctrine\DBAL\Types\DecimalType;
use Doctrine\DBAL\Types\IntegerType;
use Doctrine\DBAL\Types\JsonType;
use Doctrine\DBAL\Types\SmallIntType;
use Doctrine\DBAL\Types\TextType;
use Doctrine\Migrations\MigratorConfiguration;
use Doctrine\ORM\Tools\SchemaTool;
use OrillaCart\GiftCards\Infrastructure\WordPress\OptionGiftCardSettingsRepository;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailSettingsRepository;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\Doctrine\MigrationsFactory;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\WordPress\Extensions\TableNames;
use OrillaCart\Reviews\Infrastructure\WordPress\OptionReviewSettingsRepository;
use OrillaCart\Search\Infrastructure\EngineCatalogSearch;
use OrillaCart\Search\Infrastructure\WordPress\OptionEngineSettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionCurrencySettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionOpeningRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionStorefrontSettingsRepository;
use PHPUnit\Framework\TestCase;

/**
 * Runs inside wp-env, where the plugin is active on a real WordPress and MySQL.
 */
final class PluginDatabaseTest extends TestCase
{
    private const string OTHER_PLUGIN_TABLE = 'other_plugin_table';

    private Kernel $kernel;
    private DatabaseConfig $database;
    private Connection $connection;

    /** Where ids start after a test dropped the tables: past any the run used before. */
    private static int $ids = 0;

    protected function setUp(): void
    {
        $context = SiteContext::now();
        $this->kernel = new Kernel($context);
        $this->database = DatabaseConfig::fromWordPress();
        $this->connection = new EntityManagerFactory($this->database, $context)->create()->getConnection();
        // Before the test may drop them: the ids the tables would give next, this run's and earlier runs'.
        foreach ($this->autoIncrements() as $next) {
            self::$ids = max(self::$ids, $next);
        }
    }

    protected function tearDown(): void
    {
        $this->wpdb()->query('DROP TABLE IF EXISTS ' . $this->wpdb()->prefix . self::OTHER_PLUGIN_TABLE);
        // Leave the schema as activation left it for the next test.
        $this->migrator()->migrate();
        AddOnTablesAgain::make();
        // The plugin running these tests keeps one Doctrine session for the whole run, which still holds rows of
        // the tables dropped here: new rows must not take their ids, or it refuses them as already known.
        // A small step: the counters stay where they are left, so every run of the suite adds to them.
        self::$ids += 1_000;
        foreach (array_keys($this->autoIncrements()) as $table) {
            if (preg_match('/^\w+$/', $table) === 1) {
                $this->connection->executeStatement(\sprintf('ALTER TABLE %s AUTO_INCREMENT = %d', $table, self::$ids));
            }
        }
    }

    /**
     * @return array<string, int> the next id of each of the plugin's tables, by table
     */
    private function autoIncrements(): array
    {
        $next = [];
        foreach ($this->connection->fetchAllNumeric(
            'SELECT TABLE_NAME, AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ? AND AUTO_INCREMENT IS NOT NULL',
            [addcslashes($this->database->tablePrefix, '_%\\') . '%'],
        ) as [$table, $id]) {
            if (\is_string($table) && is_numeric($id)) {
                $next[$table] = (int) $id;
            }
        }

        return $next;
    }

    public function testActivationCreatedTheMigrationsTable(): void
    {
        self::assertContains($this->database->tablePrefix . 'migrations', $this->connection->createSchemaManager()->listTableNames());
        self::assertEquals(249, $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $this->database->tablePrefix . 'countries'));
    }

    public function testDoctrineUsesTheWordPressDatabase(): void
    {
        self::assertSame($this->wpdb()->get_var('SELECT DATABASE()'), $this->connection->fetchOne('SELECT DATABASE()'));
    }

    public function testDoctrineSharesWordPressesConnectionAndItsTransactions(): void
    {
        $wpdb = $this->wpdb();
        self::assertSame($wpdb->__get('dbh'), $this->connection->getNativeConnection(), 'one connection, not two');

        $option = 'orillacart_test_' . uniqid();
        $this->connection->beginTransaction();
        update_option($option, 'kept', false);
        $this->connection->rollBack();
        wp_cache_delete($option, 'options');
        self::assertFalse(get_option($option), 'what WordPress wrote in the shop\'s transaction went with it');

        // wpdb connects again after the server dropped it: Doctrine follows.
        $wpdb->close();
        $wpdb->db_connect();
        self::assertEquals(1, $this->connection->fetchOne('SELECT 1'));
        self::assertSame($wpdb->__get('dbh'), $this->connection->getNativeConnection());
    }

    public function testSchemaToolsSeeOnlyThePluginsTables(): void
    {
        $tables = $this->connection->createSchemaManager()->listTableNames();

        self::assertNotContains($this->wpdb()->posts, $tables);
        foreach ($tables as $table) {
            self::assertStringStartsWith($this->database->tablePrefix, $table);
        }
    }

    public function testTheMigrationsCreateExactlyTheMappedSchema(): void
    {
        $entityManager = new EntityManagerFactory($this->database, SiteContext::now())->create();
        $prefix = $this->database->tablePrefix;
        // The add-ons' tables are made by their own steps, as bin/make-migration.php has it.
        $entityManager->getConnection()->getConfiguration()->setSchemaAssetsFilter(static function (string|AbstractAsset $asset) use ($prefix): bool {
            $table = \is_string($asset) ? $asset : $asset->getName();

            return str_starts_with($table, $prefix) && !TableNames::isAddOns($table, $prefix);
        });
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        self::assertNotEmpty($metadata);
        // Doctrine Migrations keeps its own table, which no entity maps.
        $differences = array_filter(
            new SchemaTool($entityManager)->getUpdateSchemaSql($metadata),
            fn(string $sql): bool => $sql !== 'DROP TABLE ' . $this->database->tablePrefix . 'migrations',
        );
        self::assertSame([], array_values($differences), 'run npm run db:diff for a migration');
    }

    public function testFailedSqlThrowsAlthoughWordPressTurnedMysqliErrorsOff(): void
    {
        self::assertSame(MYSQLI_REPORT_OFF, new \mysqli_driver()->report_mode, 'WordPress turns mysqli errors off');

        try {
            $this->connection->executeStatement('INSERT INTO ' . $this->database->tablePrefix . 'countries (code) VALUES (NULL)');
            self::fail('A failed insert looked like a success.');
        } catch (DbalException $e) {
            self::assertStringContainsString('executing a query', $e->getMessage());
        }

        self::assertSame(MYSQLI_REPORT_OFF, new \mysqli_driver()->report_mode, 'wpdb still checks return values');
    }

    public function testUninstallDropsOnlyThePluginsTables(): void
    {
        $wpdb = $this->wpdb();
        $wpdb->query('CREATE TABLE ' . $wpdb->prefix . self::OTHER_PLUGIN_TABLE . ' (id INT)');
        $this->connection->executeStatement('CREATE TABLE ' . $this->database->tablePrefix . 'scratch (id INT)');

        $this->migrator()->uninstall();
        AddOnTablesAgain::dropped();

        $remaining = $wpdb->get_col('SHOW TABLES');
        self::assertContains($wpdb->posts, $remaining);
        self::assertContains($wpdb->prefix . self::OTHER_PLUGIN_TABLE, $remaining);
        foreach ($remaining as $table) {
            self::assertIsString($table);
            self::assertStringStartsNotWith($this->database->tablePrefix, $table);
        }
    }

    public function testAChangedPluginVersionRunsTheUpgrade(): void
    {
        // A site whose files are newer than its database: here, one without any of the plugin's tables.
        update_option(PluginLifecycle::VERSION_OPTION, '1.0.0');
        $this->migrator()->uninstall();
        AddOnTablesAgain::dropped();

        $lifecycle = $this->kernel->container()->get(PluginLifecycle::class);
        self::assertInstanceOf(PluginLifecycle::class, $lifecycle);
        $lifecycle->upgradeIfNeeded();

        $build = SiteContext::now()->build;
        self::assertSame($build, get_option(PluginLifecycle::VERSION_OPTION));
        self::assertStringStartsWith(ORILLACART_VERSION . '+20', $build, 'the version and the newest migration');
        self::assertContains($this->database->tablePrefix . 'migrations', $this->connection->createSchemaManager()->listTableNames());
        self::assertEquals(249, $this->connection->fetchOne('SELECT COUNT(*) FROM ' . $this->database->tablePrefix . 'countries'));

        // The same version built again with a migration more: the build differs, so the upgrade runs.
        update_option(PluginLifecycle::VERSION_OPTION, ORILLACART_VERSION);
        $this->migrator()->uninstall();
        AddOnTablesAgain::dropped();
        $again = new Kernel(SiteContext::now())->container()->get(PluginLifecycle::class);
        self::assertInstanceOf(PluginLifecycle::class, $again);
        $again->upgradeIfNeeded();
        self::assertSame($build, get_option(PluginLifecycle::VERSION_OPTION));
        self::assertContains($this->database->tablePrefix . 'migrations', $this->connection->createSchemaManager()->listTableNames());
    }

    public function testTheUpgradeStoresTheSettingsEveryRequestReadsAutoloaded(): void
    {
        $options = [
            OptionStorefrontSettingsRepository::OPTION,
            OptionGiftCardSettingsRepository::OPTION,
            OptionReviewSettingsRepository::OPTION,
            OptionCurrencySettingsRepository::OPTION,
            OptionOpeningRepository::OPTION,
            OptionEmailSettingsRepository::OPTION,
            OptionEngineSettingsRepository::OPTION,
            EngineCatalogSearch::OUTAGE_OPTION,
        ];
        $kept = array_map(static fn(string $option): mixed => get_option($option), $options);
        try {
            foreach ($options as $option) {
                delete_option($option);
            }
            // An earlier build saved these two without autoload.
            update_option(OptionEmailSettingsRepository::OPTION, ['from_name' => 'Shop'], false);
            update_option(OptionEngineSettingsRepository::OPTION, ['engine' => 'database', 'index' => 'orillacart'], false);
            update_option(PluginLifecycle::VERSION_OPTION, '1.0.0');

            $lifecycle = $this->kernel->container()->get(PluginLifecycle::class);
            self::assertInstanceOf(PluginLifecycle::class, $lifecycle);
            $lifecycle->upgradeIfNeeded();

            global $wpdb;
            \assert($wpdb instanceof \wpdb);
            $autoload = [];
            $rows = $wpdb->get_results($wpdb->prepare('SELECT option_name, autoload FROM %i WHERE option_name IN (' . implode(', ', array_fill(0, \count($options), '%s')) . ')', $wpdb->options, ...$options), ARRAY_N);
            self::assertIsArray($rows);
            foreach ($rows as [$name, $value]) {
                self::assertIsString($name);
                $autoload[$name] = \in_array($value, wp_autoload_values_to_autoload(), true);
            }
            ksort($autoload);
            $expected = array_fill_keys($options, true);
            ksort($expected);
            self::assertSame($expected, $autoload, 'each is there and autoloaded: reading it costs no query');
            self::assertSame('0', get_option(OptionOpeningRepository::OPTION), 'not opening soon is stored, not left missing');
            self::assertSame('Shop', \is_array($emails = get_option(OptionEmailSettingsRepository::OPTION)) ? $emails['from_name'] ?? null : null, 'what was stored stays');

            $opening = new OptionOpeningRepository();
            $opening->save(true);
            $opening->save(false);
            self::assertSame('0', get_option(OptionOpeningRepository::OPTION), 'opening again stores no, it does not delete the option');
        } finally {
            foreach ($options as $i => $option) {
                $kept[$i] === false ? delete_option($option) : update_option($option, $kept[$i], true);
            }
            update_option(PluginLifecycle::VERSION_OPTION, SiteContext::now()->build);
        }
    }

    public function testEachMigrationRunsOnTablesThatHoldRows(): void
    {
        $context = SiteContext::now();
        $fresh = function () use ($context): DatabaseMigrator {
            $entityManager = new EntityManagerFactory($this->database, $context)->create();

            return new DatabaseMigrator(new MigrationsFactory($entityManager, $this->database, $context)->create(), $entityManager);
        };
        $entityManager = new EntityManagerFactory($this->database, $context)->create();
        $migrations = new MigrationsFactory($entityManager, $this->database, $context)->create();
        $this->migrator()->uninstall();
        AddOnTablesAgain::dropped();
        $migrations->getMetadataStorage()->ensureInitialized();
        $configuration = new MigratorConfiguration()->setAllOrNothing(false);

        try {
            foreach ($migrations->getMigrationRepository()->getMigrations()->getItems() as $migration) {
                // A shop upgrading has rows in every table: a column added without a default, or a data change
                // that reads them, has to cope.
                $this->fillEmptyTables();
                $plan = $migrations->getMigrationPlanCalculator()->getPlanUntilVersion($migration->getVersion());
                $migrations->getMigrator()->migrate($plan, $configuration);
            }
            self::assertSame([], new DatabaseMigrator($migrations, $entityManager)->pending());
            foreach (['orders', 'order_lines', 'products', 'refunds', 'download_grants'] as $table) {
                self::assertTrue($this->holdsRows($this->database->tablePrefix . $table), "{$table} held rows through the migrations after it was made");
            }
        } finally {
            // The other tests start from the plugin's own tables, empty.
            $fresh()->uninstall();
            AddOnTablesAgain::dropped();
            $fresh()->migrate();
        }
    }

    /** One row in each of the plugin's tables that has none, with a plain value in every column that needs one. */
    private function fillEmptyTables(): void
    {
        $schema = $this->connection->createSchemaManager();
        $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($schema->listTableNames() as $table) {
                if ($table === $this->database->tablePrefix . 'migrations' || $this->holdsRows($table)) {
                    continue;
                }
                $row = [];
                foreach ($schema->listTableColumns($table) as $column) {
                    if ($column->getAutoincrement() || !$column->getNotnull() || $column->getDefault() !== null) {
                        continue;
                    }
                    $row[$this->connection->quoteSingleIdentifier($column->getName())] = match (true) {
                        $column->getType() instanceof IntegerType, $column->getType() instanceof BigIntType, $column->getType() instanceof SmallIntType, $column->getType() instanceof BooleanType => 1,
                        $column->getType() instanceof DecimalType => '1',
                        $column->getType() instanceof DateTimeType, $column->getType() instanceof DateTimeImmutableType => '2030-01-01 00:00:00',
                        $column->getType() instanceof DateType, $column->getType() instanceof DateImmutableType => '2030-01-01',
                        $column->getType() instanceof TextType, $column->getType() instanceof JsonType => '[]',
                        default => substr('x' . bin2hex(random_bytes(8)), 0, max(1, min(17, $column->getLength() ?? 17))),
                    };
                }
                $this->connection->insert($table, $row);
            }
        } finally {
            $this->connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    private function holdsRows(string $table): bool
    {
        return $this->connection->fetchOne("SELECT 1 FROM {$table} LIMIT 1") !== false;
    }

    private function migrator(): DatabaseMigrator
    {
        $migrator = $this->kernel->container()->get(DatabaseMigrator::class);
        self::assertInstanceOf(DatabaseMigrator::class, $migrator);

        return $migrator;
    }

    private function wpdb(): \wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(\wpdb::class, $wpdb);

        return $wpdb;
    }
}
