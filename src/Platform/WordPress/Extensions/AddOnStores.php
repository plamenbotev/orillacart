<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Upgrades\UpgradeLock;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Application\Plugin\PluginObjects;
use OrillaCart\Records\Application\PluginStores;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Whose each plugin's part of the shop's store is on this site (design 84, PLAN 1308). One option, which WordPress loads
 * with the rest, says for each name the plugin's file, so its data goes with it, and what is indexed: when a plugin
 * indexes another field, what it keeps already is indexed again, once.
 *
 * @phpstan-type Kept array{plugin: string, indexed: array<string, list<string>>}
 */
final readonly class AddOnStores implements LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_addon_stores';
    /** How many records are indexed again in one transaction. */
    private const int AT_ONCE = 1000;

    public function __construct(
        private PluginStores $stores,
        private ObjectStore $records,
        private Transactions $transactions,
        private SettingsRepository $settings,
        private PluginContext $context,
    ) {}

    /**
     * @throws TablesNotReady  on another site of the network, where the plugin is not on
     * @throws \LogicException for a mistake of the add-on's
     */
    public function open(StoreDeclaration $declaration): Store
    {
        $store = $this->stores->open($declaration);
        $plugin = plugin_basename($declaration->file);
        $wanted = ['plugin' => $plugin, 'indexed' => []];
        foreach ($declaration->objects as $type) {
            $wanted['indexed'][$type->name] = PluginObjects::indexed($type);
        }
        $kept = self::kept(get_option(self::OPTION))[$declaration->name] ?? null;
        if ($kept !== $wanted) {
            AddOnPlugins::mustBeOn($plugin, \sprintf('The store of "%s"', $declaration->name));
            if ($kept !== null && $kept['plugin'] !== $plugin && is_file(WP_PLUGIN_DIR . '/' . $kept['plugin'])) {
                throw new \LogicException(\sprintf('The store called "%s" is that of %s: another plugin needs a name of its own.', $declaration->name, $kept['plugin']));
            }
            $this->index($declaration->name, $wanted, $kept['indexed'] ?? []);
        }

        return $store;
    }

    /** Whether a site keeps a store of the plugin's, by the option it keeps them in. */
    public static function hasStoreOf(mixed $option, string $plugin): bool
    {
        return array_any(self::kept($option), static fn(array $kept): bool => $kept['plugin'] === $plugin);
    }

    /** A plugin was deleted: what it kept goes when the shop's data is to go with the shop, and waits for its return otherwise. */
    public function pluginDeleted(string $plugin): void
    {
        if (!$this->settings->load()->removeDataOnUninstall) {
            return;
        }
        $all = self::kept(get_option(self::OPTION));
        foreach ($all as $name => $kept) {
            if ($kept['plugin'] === $plugin) {
                $this->transactions->run(function () use ($name): void {
                    foreach ($this->records->owners() as $owner) {
                        // The plugin's own, and that of each of its parts.
                        if ($owner->plugin === $name) {
                            $this->records->forgetOwner($owner);
                        }
                    }
                });
                unset($all[$name]);
            }
        }
        update_option(self::OPTION, $all, true);
    }

    /**
     * Indexes the records kept before a field was indexed. Left to the next request when it cannot be done now: until
     * then a query by the new field finds only what was saved since.
     *
     * @param Kept                        $wanted
     * @param array<string, list<string>> $before what was indexed, by type
     */
    private function index(string $name, array $wanted, array $before): void
    {
        if (get_option(PluginLifecycle::VERSION_OPTION) !== $this->context->build || $this->transactions->isOpen()) {
            return;
        }
        $lock = UpgradeLock::take();
        if ($lock === null) {
            return;
        }
        try {
            foreach ($wanted['indexed'] as $type => $fields) {
                if (array_diff($fields, $before[$type] ?? []) !== []) {
                    do {
                        $done = $this->transactions->run(fn(): int => $this->records->reindex(RecordOwner::plugin($name), $type, $fields, self::AT_ONCE));
                    } while ($done >= self::AT_ONCE);
                }
            }
            update_option(self::OPTION, [$name => $wanted] + self::kept(get_option(self::OPTION)), true);
        } finally {
            $lock->release();
        }
    }

    /** @return array<string, Kept> what the option holds that can be read */
    private static function kept(mixed $option): array
    {
        $all = [];
        foreach (\is_array($option) ? $option : [] as $name => $kept) {
            if (!\is_string($name) || !\is_array($kept) || !\is_string($kept['plugin'] ?? null) || !\is_array($kept['indexed'] ?? null)) {
                continue;
            }
            $indexed = [];
            foreach ($kept['indexed'] as $type => $fields) {
                $indexed[(string) $type] = array_values(array_filter(\is_array($fields) ? $fields : [], \is_string(...)));
            }
            $all[$name] = ['plugin' => $kept['plugin'], 'indexed' => $indexed];
        }

        return $all;
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    /** The records themselves go with the shop's tables (DatabaseMigrator). */
    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }
}
