<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Shell;

use Psy\ConfigPaths;
use Psy\Configuration;

/**
 * PsySH's settings for the shop's shell, with no file of anyone else's run as it starts: not a `.psysh.php` in
 * the folder it is started from (on a shared server, anyone who can write there), not the user's PsySH config,
 * not one named by `PSYSH_CONFIG`. And the history of what was typed (secrets among it, perhaps) is never kept
 * where the web server could serve it.
 */
final class ShellConfiguration extends Configuration
{
    private string $forgotten = '';

    public function __construct(string $site, string $welcome, bool $basic)
    {
        parent::__construct(['trustProject' => 'never', 'updateCheck' => 'never', 'startupMessage' => $welcome]);
        $this->setUseExperimentalReadline(!$basic);
        $history = new ConfigPaths()->currentConfigDir();
        if ($history !== null && self::inside($history, $site)) {
            $this->forgotten = (string) tempnam(sys_get_temp_dir(), 'orillacart-shell-');
            $this->setHistoryFile($this->forgotten);
        }
    }

    public function __destruct()
    {
        if ($this->forgotten !== '' && is_file($this->forgotten)) {
            unlink($this->forgotten);
        }
    }

    /** No config file: PsySH's own search would run whatever its paths and the environment name. */
    #[\Override]
    public function getConfigFile(): ?string
    {
        return null;
    }

    /** Whether the history is kept only for this session, its folder being inside the site's. */
    public function forgetsHistory(): bool
    {
        return $this->forgotten !== '';
    }

    /** Whether $path, which may not exist yet, is $folder or inside it, links followed. */
    private static function inside(string $path, string $folder): bool
    {
        $real = realpath($folder);
        $rest = '';
        while (!file_exists($path)) {
            $parent = \dirname($path);
            if ($parent === $path) {
                return false;
            }
            $rest = '/' . basename($path) . $rest;
            $path = $parent;
        }
        $found = realpath($path);
        if ($real === false || $found === false) {
            return false;
        }
        $resolved = rtrim($found, '/') . $rest . '/';

        return str_starts_with($resolved, rtrim($real, '/') . '/');
    }
}
