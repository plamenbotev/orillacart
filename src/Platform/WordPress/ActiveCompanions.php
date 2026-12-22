<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\CompanionRefused;
use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Companion\Refusal;
use OrillaCart\Platform\PluginContext;

/**
 * The companion plugins active on this site (design 81): each active plugin whose folder holds a companion's
 * manifest, and which is OrillaCart's own (design 84): any other is refused, none of its classes loaded. Read by the core while WordPress includes it, before the plugins after it are included, so a
 * companion's own file does nothing: the core loads it.
 *
 * On a network only a companion active for the whole network counts, so every shop of it runs the same build: the
 * network's upgrades and jobs go by one build for all its shops. One active on a single site is refused, with a
 * notice saying to activate it for the network.
 */
final class ActiveCompanions
{
    /**
     * @var list<string>|null The plugins to look at instead of WordPress's lists, in tests
     */
    private static ?array $pretended = null;

    /** @var array<string, PluginContext> */
    private static array $contexts = [];

    /** The core's context on this site, with the companions it runs with: found once per process. */
    public static function context(string $coreFile, string $coreVersion): PluginContext
    {
        return self::$contexts[$coreFile . "\n" . $coreVersion] ??= new PluginContext($coreFile, $coreVersion, self::here($coreFile, $coreVersion));
    }

    /** @param string|null $pluginsFolder where the plugins are, WordPress's own unless a test says */
    public static function here(string $coreFile, string $coreVersion, ?string $pluginsFolder = null): Companions
    {
        $pluginsFolder ??= \defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : null;
        if ($pluginsFolder === null) {
            return Companions::none();
        }
        $found = [];
        $refused = [];
        [$plugins, $onOneSite] = self::activePlugins();
        foreach ([...$plugins, ...$onOneSite] as $plugin) {
            // Never the core itself; only a plugin in a folder of its own (plain()) may be a companion.
            if (\dirname($plugin) === basename(\dirname($coreFile))) {
                continue;
            }
            $file = $pluginsFolder . '/' . $plugin;
            try {
                $companion = Companion::of($file);
            } catch (CompanionRefused $refusal) {
                $refused[] = $refusal;

                continue;
            }
            if ($companion !== null && !$companion->isOurs()) {
                $refused[] = new CompanionRefused($companion->name, Refusal::NotOurs, 'only OrillaCart\'s own companions join it: a plugin of another company uses the public API, OrillaCart\Extension (docs/extensions.md).');
            } elseif ($companion !== null && \in_array($plugin, $onOneSite, true)) {
                $refused[] = new CompanionRefused($companion->name, Refusal::OneSite, 'on a network it runs only when it is active for the whole network: activate it in the network admin.');
            } elseif ($companion !== null) {
                $found[] = $companion;
            }
        }

        return Companions::load($found, $coreVersion, $refused);
    }

    /**
     * Pretends these plugins (paths under the plugins folder, as WordPress lists them) are the active ones, or with
     * null reads WordPress's lists again.
     *
     * @param list<string>|null $plugins
     */
    public static function pretend(?array $plugins): void
    {
        self::$pretended = $plugins;
        self::$contexts = [];
    }

    /**
     * The plugins that may be companions here, and on a network those active on this site only.
     *
     * @return array{list<string>, list<string>}
     */
    private static function activePlugins(): array
    {
        if (self::$pretended !== null) {
            return [self::$pretended, []];
        }
        $site = self::plain(get_option('active_plugins', []));
        if (!is_multisite()) {
            return [$site, []];
        }
        $network = get_site_option('active_sitewide_plugins', []);
        $network = self::plain(\is_array($network) ? array_keys($network) : []);

        return [$network, array_values(array_diff($site, $network))];
    }

    /**
     * A plugin's file name is WordPress's to validate when it activates it: here only a plain relative path.
     *
     * @return list<string>
     */
    private static function plain(mixed $plugins): array
    {
        return array_values(array_filter(\is_array($plugins) ? $plugins : [], static fn(mixed $plugin): bool => \is_string($plugin) && preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\.php\z#', $plugin) === 1 && !str_contains($plugin, '..')));
    }
}
