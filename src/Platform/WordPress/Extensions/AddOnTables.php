<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Data\Transactions as ApiTransactions;
use OrillaCart\Platform\Doctrine\StrictMysqli\WritesInTransaction;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Upgrades\NetworkUpgrades;
use OrillaCart\Platform\WordPress\Upgrades\UpgradeLock;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;
use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * The add-ons' own tables on this site (design 84, PLAN 1302). An add-on gives its steps each time it registers, and
 * one option, which WordPress loads with the rest, says which of them the site has run: with nothing new, that is all
 * it costs. New ones run there and then, after the shop's own tables and under the same lock, so whoever comes to a
 * site first brings it up: a visitor, a worker, or the walk through a network's sites. Until its steps are done an
 * add-on is left out; one that failed is tried again after a while, not on every request.
 */
final class AddOnTables implements LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_addon_tables';
    /** How long a failed step waits before a request tries it again, as the shop's own upgrade does. */
    private const int RETRY_AFTER_SECONDS = 600;

    /** @var array<string, Tables> those of the add-ons left out of this request, their steps not tried in it */
    private array $waiting = [];
    /** @var array<string, string> what failed in this request, by add-on */
    private array $failed = [];

    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly Transactions $transactions,
        private readonly OnceKept $onceKept,
        private readonly PluginContext $context,
        private readonly NetworkUpgrades $network,
        private readonly SettingsRepository $settings,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    public function transactions(): ApiTransactions
    {
        return new AddOnTransactions($this->transactions, $this->onceKept);
    }

    /**
     * The add-on's tables, at its last step.
     *
     * @throws TablesNotReady  while they are not: the add-on is left out of this request
     * @throws \LogicException for a mistake of the add-on's
     */
    public function open(Tables $tables): Database
    {
        $plugin = plugin_basename($tables->file);
        $kept = self::kept()[$tables->name] ?? null;
        if ($kept === null || !$kept->hasAll($tables, $plugin)) {
            $this->refuseHere($tables, $plugin);
            $this->waiting[$tables->name] = $tables;
            $this->refuseNow();
            $failed = $kept?->failed;
            if ($failed !== null && $failed['at'] > $this->clock->now()->getTimestamp() - self::RETRY_AFTER_SECONDS && $failed['hash'] === (KeptTables::hashes($tables)[$failed['step'] - 1] ?? null)) {
                throw new TablesNotReady(\sprintf('step %d failed: %s', $failed['step'], $failed['message']));
            }
            $this->bringUp($tables, $plugin);
        }

        return new AddOnDatabase($this->entities->getConnection(), $this->transactions, TableNames::of($tables, self::wpdb()->prefix));
    }

    /**
     * Runs the steps of every add-on left out of this request, those that failed lately too: the shop's own tables
     * are done, or someone asked for it.
     *
     * @return array<string, string> why, for each add-on whose tables are still not ready
     */
    public function bringUpWaiting(): array
    {
        $left = [];
        foreach ($this->waiting as $name => $tables) {
            try {
                $this->refuseNow();
                $this->bringUp($tables, plugin_basename($tables->file));
            } catch (TablesNotReady|\LogicException $e) {
                $left[$name] = $e->getMessage();
            }
        }

        return [...$this->failed, ...$left];
    }

    /** @return array<string, string> what failed, for each add-on that is on and left out for it */
    public function failures(): array
    {
        $failures = [];
        foreach (self::kept() as $name => $kept) {
            if ($kept->failed !== null && self::isOn($kept->plugin)) {
                $failures[$name] = \sprintf('%s: %s', $name, $kept->failed['message']);
            }
        }

        return $failures;
    }

    /** How many of an add-on's steps a site has run, by the option it keeps them in. */
    public static function stepsDone(mixed $option, string $name): int
    {
        return \count((KeptTables::all($option)[$name] ?? null)->done ?? []);
    }

    /** Whether a site keeps tables of the plugin's, by the option it keeps them in. */
    public static function hasTablesOf(mixed $option, string $plugin): bool
    {
        return array_any(KeptTables::all($option), static fn(KeptTables $kept): bool => $kept->plugin === $plugin);
    }

    /**
     * A plugin was deleted. Its code is gone, but the shop knows its tables by the name it gave: they go when the
     * shop's data is to go with the shop, and are kept for its return otherwise.
     */
    public function pluginDeleted(string $plugin): void
    {
        if (!$this->settings->load()->removeDataOnUninstall) {
            return;
        }
        $lock = UpgradeLock::take(30) ?? throw new \RuntimeException('Another request is changing the site\'s tables.');
        try {
            foreach (self::fresh() as $name => $kept) {
                if ($kept->plugin === $plugin) {
                    $this->drop($name);
                    self::save($name, null);
                }
            }
        } finally {
            $lock->release();
        }
    }

    private function drop(string $name): void
    {
        $connection = $this->entities->getConnection();
        $like = addcslashes(TableNames::prefix(self::wpdb()->prefix, $name), '_%\\') . '%';
        $tables = array_filter($connection->fetchFirstColumn('SHOW TABLES LIKE ' . $connection->quote($like)), \is_string(...));
        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            WritesInTransaction::apart(static function () use ($tables, $connection): void {
                foreach ($tables as $table) {
                    $connection->executeStatement(\sprintf('DROP TABLE IF EXISTS `%s`', $table));
                }
            });
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** Refuses to make tables for a plugin that is not on for this site. */
    private function refuseHere(Tables $tables, string $plugin): void
    {
        if (self::isOn($plugin)) {
            return;
        }
        // The process is on another site than it began on, with the plugins it began with.
        if (is_multisite() && ms_is_switched()) {
            throw new TablesNotReady('the plugin is not on for this site', onHere: false);
        }

        throw new \LogicException(\sprintf('The tables of "%s" name %s, which is not the main file of an active plugin.', $tables->name, $plugin));
    }

    /** Refuses to change tables at this moment. */
    private function refuseNow(): void
    {
        if (get_option(PluginLifecycle::VERSION_OPTION) !== $this->context->build) {
            throw new TablesNotReady('the shop\'s own tables come first');
        }
        if ($this->transactions->isOpen()) {
            // MySQL commits what is open around a change to a table.
            throw new TablesNotReady('the shop is in the middle of a change');
        }
    }

    private function bringUp(Tables $tables, string $plugin): void
    {
        $lock = UpgradeLock::take() ?? throw new TablesNotReady('another request is changing the site\'s tables');
        unset($this->waiting[$tables->name]);
        try {
            // Read again: the request that held the lock may have just finished.
            $kept = self::fresh()[$tables->name] ?? new KeptTables($plugin);
            if ($kept->hasAll($tables, $plugin)) {
                return;
            }
            if ($kept->hasChanged($tables)) {
                if ($kept->plugin !== $plugin) {
                    throw new \LogicException(\sprintf('The tables called "%s" are those of %s: another plugin needs a name of its own.', $tables->name, $kept->plugin));
                }
                $this->logger->warning('A step of the add-on "{name}"\'s tables says something else than when this site ran it. It does not run again: change a table with a new step.', ['name' => $tables->name]);
            }
            if (\function_exists('set_time_limit')) {
                set_time_limit(0);
            }
            ignore_user_abort(true);
            $connection = $this->entities->getConnection();
            $steps = new TableSteps(
                static function (string $sql) use ($connection): void {
                    WritesInTransaction::apart(static fn() => $connection->executeStatement($sql));
                },
                static fn(KeptTables $now) => self::save($tables->name, $now),
                // InnoDB whatever the server's default: another engine would not take part in a transaction.
                trim('ENGINE=InnoDB ' . self::wpdb()->get_charset_collate()),
            );
            $steps->run($tables, TableNames::of($tables, self::wpdb()->prefix), $kept, $plugin, $this->clock->now()->getTimestamp());
        } catch (TablesNotReady $e) {
            $this->logger->error('The tables of the add-on "{name}" could not be brought up to date, so it is left out, all it adds with it: {message} It is tried again in ten minutes, or at once by "wp orillacart migrate".', ['name' => $tables->name, 'message' => $e->getMessage(), 'exception' => $e]);

            $this->failed[$tables->name] = $e->getMessage();

            throw $e;
        } finally {
            $lock->release();
        }
        if (is_multisite() && self::isOnForNetwork($plugin)) {
            $this->network->addOnTables($tables->name, \count($tables->steps));
        }
    }

    /** Whether the plugin is on for this site: there, for the whole network, or as one WordPress always loads. */
    private static function isOn(string $plugin): bool
    {
        $active = get_option('active_plugins');

        return \is_array($active) && \in_array($plugin, $active, true)
            || self::isOnForNetwork($plugin)
            || is_file(WPMU_PLUGIN_DIR . '/' . $plugin);
    }

    private static function isOnForNetwork(string $plugin): bool
    {
        $active = is_multisite() ? get_site_option('active_sitewide_plugins') : null;

        return \is_array($active) && isset($active[$plugin]);
    }

    /** @return array<string, KeptTables> */
    private static function kept(): array
    {
        return KeptTables::all(get_option(self::OPTION));
    }

    /** @return array<string, KeptTables> as the database has them, not a cache */
    private static function fresh(): array
    {
        foreach (['alloptions', 'notoptions', self::OPTION] as $key) {
            wp_cache_delete($key, 'options');
        }

        return self::kept();
    }

    private static function save(string $name, ?KeptTables $kept): void
    {
        $all = self::kept();
        if ($kept === null) {
            unset($all[$name]);
        } else {
            $all[$name] = $kept;
        }
        update_option(self::OPTION, array_map(static fn(KeptTables $one): array => $one->toOption(), $all), true);
    }

    private static function wpdb(): \wpdb
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        \assert($wpdb instanceof \wpdb);

        return $wpdb;
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    /** The tables themselves go with the shop's, which their names begin like (DatabaseMigrator). */
    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }
}
