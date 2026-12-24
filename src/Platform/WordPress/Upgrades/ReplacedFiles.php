<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Upgrades;

use OrillaCart\Platform\WordPress\Logging\ShopLogger;

/**
 * WordPress replaces a plugin's files in a request that runs the old ones, and goes on with it: it asks for updates,
 * sends its mail. PHP loads a class when it is first used, so from then on a hook of the old version would find the new
 * version's classes, or none, and end the request with a critical error. So the old version leaves every hook just
 * before its files go (PLAN 1395); the next request is the new version's.
 */
final class ReplacedFiles
{
    /**
     * On WordPress' `upgrader_source_selection`: the new files are unpacked, and the old ones are still there.
     *
     * @param mixed $source the unpacked folder, named as the one it replaces, or an error
     */
    public static function leaveBefore(mixed $source, mixed $upgrader, string $pluginFile): void
    {
        if (!$upgrader instanceof \Plugin_Upgrader || !\is_string($source) || basename($source) !== basename(\dirname($pluginFile))) {
            return;
        }
        // What the request logged so far is kept while its classes are the ones it began with.
        ShopLogger::flushAll();
        self::leaveHooks(\dirname($pluginFile));
    }

    /** Takes every function whose code is in the folder off WordPress' hooks. */
    public static function leaveHooks(string $folder): void
    {
        $root = realpath($folder);
        $hooks = $GLOBALS['wp_filter'] ?? null;
        if ($root === false || !\is_array($hooks)) {
            return;
        }
        foreach ($hooks as $hook) {
            if (!$hook instanceof \WP_Hook) {
                continue;
            }
            foreach ($hook->callbacks as $priority => $callbacks) {
                foreach (\is_array($callbacks) ? $callbacks : [] as $key => $callback) {
                    $function = \is_array($callback) ? $callback['function'] ?? null : null;
                    if (\is_callable($function) && str_starts_with(self::file($function), $root . \DIRECTORY_SEPARATOR)) {
                        // By its place: one the shop guards (GuardedCallback) stands in another's, where remove_filter() does not look.
                        unset($hook->callbacks[$priority][$key]);
                    }
                }
            }
        }
    }

    /** The file a function's code is in, as PHP loaded it; none for PHP's own. */
    private static function file(callable $function): string
    {
        $code = \is_object($function) && !$function instanceof \Closure ? new \ReflectionClass($function) : new \ReflectionFunction($function(...));

        return (string) $code->getFileName();
    }
}
