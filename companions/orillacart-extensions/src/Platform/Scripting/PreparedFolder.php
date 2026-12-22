<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\Scripting;

use OrillaCartExtensions\Platform\OwnPlugin;

/**
 * Where the prepared programs are kept: wp-content/cache/orillacart-extensions/<build>. All of it can be made again.
 * The folder is closed to the web, and not used while every user of the server may write to it or to a folder it is
 * in: another user's file there would be read as the shop's.
 */
final readonly class PreparedFolder
{
    /** What the web server is told: hand out nothing (Apache 2.4 and 2.2, IIS, and any other by an empty page). */
    private const array CLOSED = [
        '.htaccess' => "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n",
        'web.config' => '<configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>',
        'index.php' => "<?php\n",
    ];
    private const int ANYONE_WRITES = 0o002;
    private const int STICKY = 0o1000;

    /** @param string|null $cache the site's cache folder; null for WordPress's own, wp-content/cache */
    public function __construct(private OwnPlugin $plugin, private ?string $cache = null) {}

    /** The folder, made when missing; null when there is none to write to, or none to trust. */
    public function path(): ?string
    {
        $root = $this->root();
        if ($root === null) {
            return null;
        }
        $folder = $root . '/' . $this->name();
        if (!is_dir($folder) && !@mkdir($folder, 0o755, true) && !is_dir($folder)) {
            return null;
        }
        if (!is_writable($folder) || self::openTo($folder) || self::openTo($root) || self::openTo(\dirname($root), true)) {
            return null;
        }
        foreach (self::CLOSED as $file => $text) {
            if (!is_file($root . '/' . $file) && @file_put_contents($root . '/' . $file, $text) === false) {
                return null;
            }
        }

        return $folder;
    }

    /** Clears what other builds kept. */
    public function clearOld(): void
    {
        foreach ((array) glob($this->root() . '/*', \GLOB_ONLYDIR) as $folder) {
            if (basename((string) $folder) !== $this->name()) {
                self::remove((string) $folder);
            }
        }
    }

    /** Clears everything kept, the folder too. */
    public function clear(): void
    {
        $root = $this->root();
        if ($root !== null && is_dir($root) && !is_link($root)) {
            foreach ((array) glob($root . '/*', \GLOB_ONLYDIR) as $folder) {
                self::remove((string) $folder);
            }
            self::remove($root);
        }
    }

    private function root(): ?string
    {
        $cache = $this->cache ?? (\defined('WP_CONTENT_DIR') ? WP_CONTENT_DIR . '/cache' : null);

        return $cache === null ? null : $cache . '/orillacart-extensions';
    }

    private function name(): string
    {
        return preg_replace('/[^A-Za-z0-9.+-]/', '_', $this->plugin->build()) ?? 'build';
    }

    /** Whether every user may put a file of their own in the folder's way; in a sticky one each changes only their own. */
    private static function openTo(string $folder, bool $stickyWillDo = false): bool
    {
        clearstatcache(true, $folder);
        $mode = fileperms($folder);

        return $mode === false || (($mode & self::ANYONE_WRITES) !== 0 && !($stickyWillDo && ($mode & self::STICKY) !== 0));
    }

    /** A folder with the files in it: programs are kept in no folder deeper. A link is left as it is. */
    private static function remove(string $folder): void
    {
        if (is_link($folder)) {
            return;
        }
        foreach (array_diff((array) @scandir($folder), ['.', '..']) as $file) {
            @unlink($folder . '/' . $file);
        }
        @rmdir($folder);
    }
}
