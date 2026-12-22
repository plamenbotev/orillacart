<?php

declare(strict_types=1);

namespace OrillaCart\Platform;

use OrillaCart\Platform\Companion\Companions;

/**
 * Where and which version of the plugin is running. Set at runtime, never compiled into the container,
 * because the container is compiled on the build machine.
 */
final readonly class PluginContext
{
    public string $dir;

    /**
     * The version and the newest migration of these files, "2.0.0+20261024082543": what upgrades and the compiled
     * caches go by, so files rebuilt under the same version (a fixed release, a development build) still bring
     * their schema and drop the mapping cached for the old one. With companions (design 81) theirs follow, as in
     * "2.0.0+20261024082543 extensions-2.0.0+20261101120000": one installed, removed or updated is a new build too.
     */
    public string $build;

    public Companions $companions;

    public function __construct(
        public string $pluginFile,
        public string $version,
        ?Companions $companions = null,
    ) {
        $this->dir = \dirname($pluginFile);
        $this->companions = $companions ?? Companions::none();
        $own = self::buildOf($this->dir, $version);
        $theirs = $this->companions->build();
        $this->build = $theirs === '' ? $own : $own . ' ' . $theirs;
    }

    /**
     * The build of the files on disk now, read again from the plugin's header and migrations: another than $build
     * once the plugin was updated under a process that started before, such as a worker that runs for hours.
     */
    public function filesBuild(): string
    {
        clearstatcache();
        $own = self::buildOf($this->dir, self::headerVersion($this->pluginFile) ?? $this->version);
        $theirs = implode(' ', array_map(static fn($companion): string => $companion->name . '-' . $companion->filesBuild(), $this->companions->loaded));

        return $theirs === '' ? $own : $own . ' ' . $theirs;
    }

    /** The Version: line of a plugin file's header, as WordPress reads it; null without one. */
    public static function headerVersion(string $pluginFile): ?string
    {
        $head = @file_get_contents($pluginFile, false, null, 0, 8192);
        if (!\is_string($head) || preg_match('/^[ \t\/*#@]*Version:(.*)$/mi', $head, $match) !== 1 || trim($match[1]) === '') {
            return null;
        }

        return trim($match[1]);
    }

    /** A plugin's build: its version and its newest migration, the core's or a companion's. */
    public static function buildOf(string $dir, string $version): string
    {
        $migrations = glob($dir . '/migrations/Version*.php');
        $migrations = $migrations === false ? [] : $migrations;

        return $migrations === [] ? $version : $version . '+' . substr(basename((string) max($migrations), '.php'), \strlen('Version'));
    }

    public function path(string $relative): string
    {
        return $this->dir . '/' . ltrim($relative, '/');
    }
}
