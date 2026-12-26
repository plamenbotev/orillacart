<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * The plugins that said they keep something of people (Registry::personalData) and do not run now: switched off, or left
 * out for a mistake. What they keep is still there and only they can forget it, so nobody is erased meanwhile. The
 * plugins that said so are remembered by their folder while they run; one is let go of when it runs and says otherwise,
 * or when it is deleted. On a network one that is on for another site alone is not loaded when that site is asked from
 * here, so it does not run either.
 */
#[AsHook('wp_loaded', method: 'remember', priority: 6)]
final readonly class SwitchedOffHolders implements LifecycleListener
{
    public const string OPTION = 'orillacart_addon_holders';

    public function __construct(private WordPressExtensions $extensions) {}

    public function remember(): void
    {
        $kept = self::kept();
        $now = array_values(array_unique([...$this->running(), ...$this->notRunning()]));
        sort($now);
        if ($now !== $kept) {
            update_option(self::OPTION, $now, true);
        }
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }

    /** @return list<string> what the owner knows each by */
    public function names(): array
    {
        $folders = $this->notRunning();
        if ($folders === []) {
            return [];
        }
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $names = [];
        foreach (get_plugins() as $plugin => $about) {
            $name = $about['Name'] ?? null;
            $names[self::folderOf((string) $plugin)] ??= \is_string($name) && $name !== '' ? $name : null;
        }

        return array_map(static fn(string $folder): string => $names[$folder] ?? $folder, $folders);
    }

    /** @return list<string> */
    private function running(): array
    {
        return array_values(array_filter(array_map(static fn(object $holder): ?string => self::pluginOf((string) new \ReflectionObject($holder)->getFileName()), $this->extensions->personalDataHolders()), static fn(?string $folder): bool => $folder !== null));
    }

    /** @return list<string> */
    private function notRunning(): array
    {
        $kept = self::kept();
        if ($kept === []) {
            return [];
        }
        $running = $this->running();
        $leftOut = array_map(self::pluginOf(...), $this->extensions->leftOut());
        $loaded = array_map(self::folderOf(...), array_filter(self::active(), self::isLoaded(...)));

        return array_values(array_filter($kept, static fn(string $folder): bool => !\in_array($folder, $running, true)
            && file_exists(WP_PLUGIN_DIR . '/' . $folder)
            && (!\in_array($folder, $loaded, true) || \in_array($folder, $leftOut, true))));
    }

    /** @return list<string> */
    private static function kept(): array
    {
        $kept = get_option(self::OPTION);

        return \is_array($kept) ? array_values(array_filter($kept, \is_string(...))) : [];
    }

    /** @return list<string> the plugins on for this site, each by its main file */
    private static function active(): array
    {
        $here = get_option('active_plugins');
        $everywhere = is_multisite() ? get_site_option('active_sitewide_plugins') : [];

        return array_values(array_filter([...(\is_array($here) ? $here : []), ...array_keys(\is_array($everywhere) ? $everywhere : [])], \is_string(...)));
    }

    /** Whether this process runs the plugin: it loaded those of the site it began on. */
    private static function isLoaded(string $plugin): bool
    {
        $file = realpath(WP_PLUGIN_DIR . '/' . $plugin);

        return $file !== false && \in_array($file, get_included_files(), true);
    }

    /** The folder of the plugin a file is in; null for one of a theme, or of a plugin that is always on. */
    private static function pluginOf(string $file): ?string
    {
        $inPlugins = $file === '' ? '' : plugin_basename($file);

        return $inPlugins !== '' && is_file(WP_PLUGIN_DIR . '/' . $inPlugins) ? self::folderOf($inPlugins) : null;
    }

    private static function folderOf(string $plugin): string
    {
        return explode('/', $plugin, 2)[0];
    }
}
