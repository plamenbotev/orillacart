<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Extensions\AddOnStores;
use OrillaCart\Platform\WordPress\Extensions\AddOnTables;
use OrillaCart\Platform\WordPress\Extensions\AskBeforeAccountsGo;
use OrillaCart\Platform\WordPress\Upgrades\NetworkControl;
use OrillaCart\Platform\WordPress\Upgrades\NetworkUpgrades;
use OrillaCart\Platform\WordPress\Upgrades\ReplacedFiles;
use OrillaCart\Platform\WordPress\Upgrades\SiteUpgrades;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Domain\ContractBroken;
use Psr\Log\LoggerInterface;

/**
 * Connects the plugin to WordPress: the only place that registers the lifecycle hooks.
 */
final class Plugin
{
    private const string RETRY_UPGRADE = 'orillacart_retry_upgrade';
    /** How long a failed upgrade waits before a request tries it again by itself. */
    private const int RETRY_AFTER_SECONDS = 600;

    /** The kernel boot() made: the one WordPress' hooks and REST routes run on in this process. */
    private static ?Kernel $booted = null;

    /** Whether the network's hooks are on in this process (followTheNetwork). */
    private static bool $following = false;

    /**
     * The kernel the plugin booted in this process, if it did. For what runs many requests in one process (the
     * integration tests put the database back between classes, and have it forget the entities it loaded).
     */
    public static function booted(): ?Kernel
    {
        return self::$booted;
    }

    public static function boot(string $pluginFile, string $version): void
    {
        $context = new PluginContext($pluginFile, $version);
        $kernel = self::$booted = new Kernel($context);
        // A rule of the code broken (design 79): a mistake to fix when debugging, reported on a live shop.
        Contract::configure(\defined('WP_DEBUG') && WP_DEBUG, static function (ContractBroken $broken) use ($kernel): void {
            $logger = $kernel->container()->get(LoggerInterface::class);
            if ($logger instanceof LoggerInterface) {
                $logger->error('A rule of the code was broken: {rule} Tell the plugin\'s makers; the shop went on.', ['rule' => $broken->getMessage(), 'exception' => $broken]);
            }
        });

        // Network-wide on a multisite, every site gets the shop: each has its own tables, pages and roles.
        register_activation_hook(
            $pluginFile,
            static fn(bool $networkWide = false) => self::onSites($networkWide, $context, static fn(Kernel $site) => self::activate($site)),
        );
        register_deactivation_hook(
            $pluginFile,
            static fn(bool $networkWide = false) => self::onSites($networkWide, $context, static fn(Kernel $site) => self::lifecycle($site)->deactivate()),
        );
        if (is_multisite()) {
            self::followTheNetwork($context);
            NetworkControl::boot($pluginFile, $version);
        } else {
            self::followDeletedPlugins($context);
        }

        // The last on this filter: another may still refuse the new files.
        add_filter('upgrader_source_selection', static function (mixed $source, mixed $remote = null, mixed $upgrader = null) use ($pluginFile): mixed {
            ReplacedFiles::leaveBefore($source, $upgrader, $pluginFile);

            return $source;
        }, \PHP_INT_MAX, 3);

        // After an update the files change without a new activation: the first request after it catches up the
        // schema, whatever kind of request it is, so the shop never runs new code on old tables for long.
        // Late on init: the upgrade's steps need post types, rewrite rules and translations.
        add_action('init', static fn() => self::upgrade($kernel, $context), 999);
        add_action('admin_notices', static fn() => self::upgradeNotice($context));
        add_action('admin_post_' . self::RETRY_UPGRADE, static fn() => self::retryUpgrade());

        $integration = $kernel->container()->get(WordPressIntegration::class);
        \assert($integration instanceof WordPressIntegration);
        $integration->register();
    }

    /**
     * Turns the shop on for a site. Where its tables cannot be made (an old database server, a user without the
     * rights), WordPress would say only that the plugin "triggered a fatal error": this says why, and WordPress leaves
     * the plugin off. A second try goes on from the step that failed.
     */
    private static function activate(Kernel $site): void
    {
        try {
            self::lifecycle($site)->activate();
        } catch (\Throwable $e) {
            $logger = $site->container()->get(LoggerInterface::class);
            if ($logger instanceof LoggerInterface) {
                $logger->error('OrillaCart could not be activated: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            }
            wp_die(
                \sprintf(
                    '<p><strong>%1$s</strong></p><p><code>%2$s</code></p><p>%3$s</p>',
                    esc_html__('OrillaCart could not make its database tables, so it was not turned on. The error:', 'orillacart'),
                    esc_html($e->getMessage()),
                    esc_html__('It needs MySQL 8.0 or MariaDB 10.6, and a database user with all rights on the site\'s database, REFERENCES among them. Put that right, or ask your host to, and activate it again.', 'orillacart'),
                ),
                esc_html__('OrillaCart was not turned on', 'orillacart'),
                ['response' => 500, 'back_link' => true],
            );
        }
    }

    /**
     * Brings the database up to the files' version, once (SiteUpgrades). A failure is not tried again on every
     * request for a while, so a migration that cannot run does not slow down or break the whole site.
     */
    private static function upgrade(Kernel $kernel, PluginContext $context): void
    {
        if (get_option(PluginLifecycle::VERSION_OPTION) === $context->build) {
            return;
        }
        $failed = get_option(PluginLifecycle::UPGRADE_FAILED_OPTION);
        if (\is_array($failed) && ($failed['version'] ?? null) === $context->build && \is_int($failed['at'] ?? null) && $failed['at'] > time() - self::RETRY_AFTER_SECONDS) {
            return;
        }
        $upgrades = new SiteUpgrades($context);
        // The first shop of a network to see the update begins the network's walk through the others.
        if ($upgrades->upgradeHere($kernel)->isUpgraded() && is_multisite()) {
            new NetworkUpgrades($upgrades, $context)->start();
        }
    }

    private static function upgradeNotice(PluginContext $context): void
    {
        $failed = get_option(PluginLifecycle::UPGRADE_FAILED_OPTION);
        if (!\is_array($failed) || ($failed['version'] ?? null) !== $context->build || !current_user_can('activate_plugins')) {
            return;
        }
        printf(
            '<div class="notice notice-error"><p><strong>%1$s</strong> %2$s</p><p><code>%3$s</code></p><p>%4$s <a href="%5$s">%6$s</a></p></div>',
            esc_html__('OrillaCart could not update its database.', 'orillacart'),
            esc_html__('The shop may not work until it does. The error:', 'orillacart'),
            esc_html(\is_string($failed['message'] ?? null) ? $failed['message'] : ''),
            esc_html__('Run wp orillacart migrate, or', 'orillacart'),
            esc_url(wp_nonce_url(admin_url('admin-post.php?action=' . self::RETRY_UPGRADE), self::RETRY_UPGRADE)),
            esc_html__('try again now', 'orillacart'),
        );
    }

    private static function retryUpgrade(): void
    {
        if (!current_user_can('activate_plugins')) {
            wp_die(esc_html__('You may not do this.', 'orillacart'), 403);
        }
        check_admin_referer(self::RETRY_UPGRADE);
        // The next request tries at once; this one is past init.
        delete_option(PluginLifecycle::UPGRADE_FAILED_OPTION);
        $back = wp_get_referer();
        wp_safe_redirect($back === false ? admin_url() : $back);
        exit;
    }

    public static function uninstall(string $pluginFile): void
    {
        // Every site of a network, each its tables, files and content: not cut off by the host's time limit, nor
        // by the browser leaving the plugins screen.
        if (\function_exists('set_time_limit')) {
            set_time_limit(0);
        }
        ignore_user_abort(true);
        // the version only matters for upgrades, which never run during uninstall
        $context = new PluginContext($pluginFile, '');
        self::onSites(true, $context, static fn(Kernel $site) => self::lifecycle($site)->uninstall());
        if (is_multisite()) {
            new NetworkUpgrades(new SiteUpgrades($context), $context)->forget();
        }
    }

    /**
     * A site added to a network where the plugin is on for every site is set up like the others; a deleted
     * site's shop goes with it, its tables (WordPress drops only its own) and its download files. Hooked once,
     * by the shop or by Network Updates for OrillaCart (NetworkControl): with the shop on only some sites, the main site runs
     * just the network plugin, and a site deleted there kept its shop's tables (review OC-008).
     */
    public static function followTheNetwork(PluginContext $context): void
    {
        if (self::$following) {
            return;
        }
        self::$following = true;
        add_action('wp_initialize_site', static function (\WP_Site $site) use ($context): void {
            if (!\function_exists('is_plugin_active_for_network')) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }
            if (is_plugin_active_for_network(plugin_basename($context->pluginFile))) {
                self::onSite((int) $site->blog_id, $context, static fn(Kernel $kernel) => self::lifecycle($kernel)->activate());
            }
        }, 900);
        // Before WordPress drops the site's tables at priority 10, while its options still say whether it had the shop.
        add_action('wp_uninitialize_site', static function (\WP_Site $site) use ($context): void {
            self::onSite((int) $site->blog_id, $context, static function (Kernel $kernel): void {
                if (get_option(PluginLifecycle::VERSION_OPTION) !== false) {
                    self::lifecycle($kernel)->uninstallSite();
                }
            });
        }, 5);
        self::followDeletedPlugins($context);
        // A user deleted from the network stops being a customer of every shop on it; deleted_user covers this site.
        add_action('wpmu_delete_user', static function (int $userId) use ($context): void {
            // Every shop is asked before any lets go of the customer: one whose add-on cannot forget them stops it.
            foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
                self::onSite((int) $siteId, $context, static function (Kernel $kernel) use ($userId, $context): void {
                    $stored = get_option(PluginLifecycle::VERSION_OPTION);
                    if ($stored !== false) {
                        // A shop nobody visited since an update is brought up first: asking and forgetting run the new code.
                        if ($stored !== $context->build && !new SiteUpgrades($context)->upgradeHere($kernel, wait: 30)->isUpToDate()) {
                            AskBeforeAccountsGo::couldNotAsk();
                        }
                        $asked = $kernel->container()->get(AskBeforeAccountsGo::class);
                        \assert($asked instanceof AskBeforeAccountsGo);
                        $asked->forget($userId);
                    }
                });
            }
            foreach (get_sites(['fields' => 'ids', 'number' => 0, 'site__not_in' => [get_current_blog_id()]]) as $siteId) {
                self::onSite((int) $siteId, $context, static function (Kernel $kernel) use ($userId): void {
                    if (get_option(PluginLifecycle::VERSION_OPTION) !== false) {
                        $customers = $kernel->container()->get(CustomerService::class);
                        \assert($customers instanceof CustomerService);
                        $customers->forget($userId);
                    }
                });
            }
        });
    }

    /** A plugin deleted takes its own tables and what it kept in the shop's store with it (design 84), on every site that kept some. */
    private static function followDeletedPlugins(PluginContext $context): void
    {
        add_action('deleted_plugin', static function (string $plugin, bool $deleted) use ($context): void {
            // The shop itself: its uninstall has done its part, and its classes are gone by now (bin/smoke-test-release).
            if (!$deleted || $plugin === plugin_basename($context->pluginFile)) {
                return;
            }
            foreach (is_multisite() ? get_sites(['fields' => 'ids', 'number' => 0]) : [get_current_blog_id()] as $siteId) {
                $kept = static fn(string $option): mixed => is_multisite() ? get_blog_option((int) $siteId, $option) : get_option($option);
                if (AddOnTables::hasTablesOf($kept(AddOnTables::OPTION), $plugin) || AddOnStores::hasStoreOf($kept(AddOnStores::OPTION), $plugin)) {
                    self::onSite((int) $siteId, $context, static function (Kernel $kernel) use ($plugin): void {
                        $tables = $kernel->container()->get(AddOnTables::class);
                        \assert($tables instanceof AddOnTables);
                        $tables->pluginDeleted($plugin);
                        $stores = $kernel->container()->get(AddOnStores::class);
                        \assert($stores instanceof AddOnStores);
                        $stores->pluginDeleted($plugin);
                    });
                }
            }
        }, 10, 2);
    }

    /**
     * Runs a step on this site, or with $network on every site of a network.
     *
     * @param \Closure(Kernel): void $step
     */
    private static function onSites(bool $network, PluginContext $context, \Closure $step): void
    {
        if (!$network || !is_multisite()) {
            $step(new Kernel($context));

            return;
        }
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            self::onSite((int) $siteId, $context, $step);
        }
    }

    /**
     * @param \Closure(Kernel): void $step
     */
    private static function onSite(int $siteId, PluginContext $context, \Closure $step): void
    {
        SiteKernels::run($siteId, $context, $step);
    }

    private static function lifecycle(Kernel $kernel): PluginLifecycle
    {
        $lifecycle = $kernel->container()->get(PluginLifecycle::class);
        \assert($lifecycle instanceof PluginLifecycle);

        return $lifecycle;
    }
}
