<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\AssetFiles;
use OrillaCart\Shared\WordPress\Transients;
use Psr\Log\LoggerInterface;

/**
 * An extension's assets under the site's uploads folder (`uploads/orillacart/extensions/<extension>/`), which
 * the web server serves as any upload; on a network each site has its own uploads. A file is written as
 * `<name>-<hash>.<ext>`, so its URL changes with its content, and is sent to be asked for again on each use, so
 * one taken down is not kept in use from a cache (PLAN 980). The folder has an `.htaccess` that lets Apache serve
 * only such files, as files with no handler, and refuses every other.
 *
 * Only what changes what an extension serves writes here, one at a time under a lock: enabling, switching off,
 * stopping and uninstalling an extension, the plugin's own lifecycle, and Site Health making the folder right.
 * Each makes an extension's folder hold exactly what it should serve. A page only reads (PLAN 978).
 */
final readonly class UploadedAssetFiles implements AssetFiles
{
    private const string FOLDER = 'orillacart/extensions';
    /** The folder of the web server probe: an extension id begins with a letter, so none has it. */
    private const string PROBE_FOLDER = '0probe';
    private const string PROBE = 'orillacart extension files probe';
    private const string CHECK_TRANSIENT = 'orillacart_extension_files_check';
    /** Beside the folder, not in it: what makes changes of the folder one at a time. */
    private const string LOCK_FILE = 'orillacart/.extension-files.lock';
    /**
     * Apache's rules for the folder, an allowlist: the files the shop writes (`<name>-<12 hex>.js|css|svg`, the
     * name as Package::ASSET allows it) are served as files, with no handler; every other file is refused, so
     * nothing put there by other means is served or run, whatever handlers the server's setup adds by name.
     */
    public const string HTACCESS = <<<'APACHE'
        # Written by OrillaCart: only the extensions' scripts, stylesheets and SVGs are served, as files; nothing else.
        <IfModule mod_authz_core.c>
            Require all denied
        </IfModule>
        <IfModule !mod_authz_core.c>
            Order deny,allow
            Deny from all
        </IfModule>
        <FilesMatch "^[a-z0-9_-]+(\.(min|[0-9]+))*-[0-9a-f]{12}\.(js|css|svg)\z">
            <IfModule mod_authz_core.c>
                Require all granted
            </IfModule>
            <IfModule !mod_authz_core.c>
                Order allow,deny
                Allow from all
            </IfModule>
            SetHandler none
            <IfModule mod_headers.c>
                Header set X-Content-Type-Options "nosniff"
                # Asked again on each use: a file the shop took down (its extension switched off) is not kept in use.
                Header set Cache-Control "no-cache"
            </IfModule>
        </FilesMatch>
        <FilesMatch "\.svg\z">
            <IfModule mod_headers.c>
                # An SVG opened at its own address draws, and runs nothing.
                Header set Content-Security-Policy "script-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'"
            </IfModule>
        </FilesMatch>
        <IfModule mod_php.c>
            php_flag engine off
        </IfModule>
        <IfModule mod_php7.c>
            php_flag engine off
        </IfModule>

        APACHE;

    public function __construct(private ?LoggerInterface $logger = null) {}

    public function sync(string $extension, \Closure $files): array
    {
        $folder = $this->folder() . '/' . $extension;
        $done = $this->locked(function ($lock) use ($folder, $files): array {
            // Switched off: whoever still runs writes nothing (PLAN 995).
            if (self::isOff($lock)) {
                return [];
            }
            $wanted = $files();
            if ($wanted === null) {
                return [];
            }
            $names = [];
            foreach ($wanted as $name => $content) {
                $names[self::fileName($name, $content)] = $content;
            }

            return $this->makeRight($folder, $names);
        });

        return $this->report($done ?? [$folder]);
    }

    public function prune(\Closure $extensions): array
    {
        $root = $this->folder();
        $done = $this->locked(static function ($lock) use ($root, $extensions): array {
            $names = is_dir($root) && !self::isOff($lock) ? @scandir($root) : [];
            if ($names === false) {
                return [$root];
            }
            $installed = $extensions();
            $left = [];
            foreach ($names as $name) {
                if (\in_array($name, ['.', '..', '.htaccess', self::PROBE_FOLDER], true) || \in_array($name, $installed, true)) {
                    continue;
                }
                array_push($left, ...self::remove($root . '/' . $name));
            }

            return $left;
        });

        return $this->report($done ?? [$root]);
    }

    /**
     * The lock keeps saying "off" after this, and stays, even when the plugin is deleted: a request that began
     * before, and runs on, reads it and writes nothing (PLAN 995).
     */
    public function clear(): array
    {
        $root = $this->folder();
        $done = $this->locked(static function ($lock) use ($root): array {
            $left = self::say($lock, 'off') ? [] : [self::lockFile()];

            return [...$left, ...self::remove($root)];
        });

        return $this->report($done ?? [$root]);
    }

    /**
     * The plugin is switched on or updated: files may be written again.
     *
     * @return list<string> what could not be made so
     */
    public function switchOn(): array
    {
        return $this->report($this->locked(static fn($lock): array => self::say($lock, 'on') ? [] : [self::lockFile()]) ?? [self::lockFile()]);
    }

    public function url(string $extension, string $name, string $content): ?string
    {
        $relative = self::FOLDER . '/' . $extension . '/' . self::fileName($name, $content);
        $uploads = wp_upload_dir(null, false);

        return is_file($uploads['basedir'] . '/' . $relative) ? $uploads['baseurl'] . '/' . $relative : null;
    }

    /**
     * What the web server does with the folder, as a browser would see it: whether it refuses a file the shop did
     * not write (`.htaccess` read: Apache with AllowOverride), and whether it sends the shop's files with
     * `nosniff`, and an SVG with the policy that keeps it from running script. Probed over HTTP with files in a
     * folder no extension can have (ids begin with a letter), remembered for a day.
     *
     * @return array{refuses: bool|null, headers: bool|null, rule: string} null where the probe could not run
     */
    public function serving(bool $fresh = false): array
    {
        $uploads = wp_upload_dir(null, false);
        $folder = $uploads['basedir'] . '/' . self::FOLDER;
        $url = $uploads['baseurl'] . '/' . self::FOLDER;
        $rule = self::nginxRule('/' . trim((string) wp_make_link_relative($url), '/'));
        $cached = get_transient(self::CHECK_TRANSIENT);
        if (!$fresh && \is_array($cached) && \array_key_exists('refuses', $cached) && \array_key_exists('headers', $cached)) {
            return ['refuses' => \is_bool($cached['refuses']) ? $cached['refuses'] : null, 'headers' => \is_bool($cached['headers']) ? $cached['headers'] : null, 'rule' => $rule];
        }
        // The probe writes in the folder: under the lock, and only while the plugin's files are switched on (PLAN 1000).
        $probed = $this->locked(static function ($lock) use ($folder, $url): ?array {
            if (self::isOff($lock)) {
                return null;
            }
            $probes = $folder . '/' . self::PROBE_FOLDER;
            if (!is_dir($probes) && !wp_mkdir_p($probes)) {
                return null;
            }
            self::guard($folder);
            $files = ['probe.txt' => self::PROBE, 'probe-000000000000.css' => '/* ' . self::PROBE . ' */', 'probe-000000000000.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><!-- ' . self::PROBE . ' --></svg>'];
            foreach ($files as $name => $content) {
                file_put_contents($probes . '/' . $name, $content);
            }
            $get = static fn(string $name): array|\WP_Error => wp_remote_get($url . '/' . self::PROBE_FOLDER . '/' . $name, ['timeout' => 5, 'sslverify' => false, 'redirection' => 0]);
            $plain = $get('probe.txt');
            $css = $get('probe-000000000000.css');
            $svg = $get('probe-000000000000.svg');
            foreach (array_keys($files) as $name) {
                @unlink($probes . '/' . $name);
            }
            @rmdir($probes);
            $served = static fn(array|\WP_Error $r): bool => !$r instanceof \WP_Error && wp_remote_retrieve_response_code($r) === 200 && str_contains(wp_remote_retrieve_body($r), self::PROBE);
            $header = static function (array|\WP_Error $r, string $name): string {
                $value = $r instanceof \WP_Error ? '' : wp_remote_retrieve_header($r, $name);

                // Sent twice, a header is a list: what a browser reads is all of them.
                return strtolower(trim(\is_array($value) ? implode(', ', array_filter($value, '\is_string')) : $value));
            };
            $refuses = $plain instanceof \WP_Error ? null : !$served($plain);
            $headers = !$served($css) || !$served($svg) ? null : $header($css, 'x-content-type-options') === 'nosniff' && $header($svg, 'x-content-type-options') === 'nosniff' && str_contains($header($svg, 'content-security-policy'), "script-src 'none'");
            Transients::keep(self::CHECK_TRANSIENT, ['refuses' => $refuses, 'headers' => $headers], DAY_IN_SECONDS);

            return ['refuses' => $refuses, 'headers' => $headers];
        });

        return ['refuses' => $probed['refuses'] ?? null, 'headers' => $probed['headers'] ?? null, 'rule' => $rule];
    }

    /**
     * The same rules for nginx, which reads no `.htaccess`: in the folder, only the files the shop writes, with
     * their headers; nothing else, and no PHP (a `^~` location is not handed to the PHP location).
     */
    public static function nginxRule(string $path): string
    {
        $quoted = preg_quote($path);
        $name = '[a-z0-9_]+/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(\\.(min|[0-9]+))*-[0-9a-f]{12}';

        // \z, not $: PCRE's $ also matches before a newline at the end (PLAN 981).
        return <<<NGINX
            location ^~ {$path}/ {
                location ~ "^{$quoted}/{$name}\\.(js|css)\\z" {
                    allow all;
                    add_header X-Content-Type-Options "nosniff" always;
                    add_header Cache-Control "no-cache" always;
                }
                location ~ "^{$quoted}/{$name}\\.svg\\z" {
                    allow all;
                    add_header X-Content-Type-Options "nosniff" always;
                    add_header Cache-Control "no-cache" always;
                    add_header Content-Security-Policy "script-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'" always;
                }
                deny all;
            }
            NGINX;
    }

    public function folderUrl(string $extension): string
    {
        return wp_upload_dir(null, false)['baseurl'] . '/' . self::FOLDER . '/' . $extension . '/';
    }

    /**
     * Writes the folder's `.htaccess` when it is missing or not the shop's as it is now; whether it is the shop's
     * after, read back.
     */
    public static function guard(string $folder): bool
    {
        $file = $folder . '/.htaccess';
        if (!is_dir($folder)) {
            return false;
        }
        if (!is_file($file) || file_get_contents($file) !== self::HTACCESS) {
            @file_put_contents($file, self::HTACCESS, \LOCK_EX);
            clearstatcache(true, $file);
        }

        return is_file($file) && file_get_contents($file) === self::HTACCESS;
    }

    /** `icons/star.svg` → `icons/star-<12 hex of the content>.svg`. */
    private static function fileName(string $name, string $content): string
    {
        $dot = strrpos($name, '.');
        $base = $dot === false ? $name : substr($name, 0, $dot);
        $suffix = $dot === false ? '' : substr($name, $dot);

        return $base . '-' . substr(hash('xxh128', $content), 0, 12) . $suffix;
    }

    private function folder(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/' . self::FOLDER;
    }

    /**
     * Makes the folder hold these files and nothing else; no file means no folder. The folder's rules go first,
     * read back: without them nothing is published (PLAN 997). Every missing file is written aside, under a name
     * the web server refuses, and only when all are, put in place, so a page sees the old set or the new (PLAN 996).
     * What is not among them goes in any case: taking down is never held back.
     *
     * @param array<string, string> $files path in the folder → content
     *
     * @return list<string> what could not be made right
     */
    private function makeRight(string $folder, array $files): array
    {
        if ($files === []) {
            return self::remove($folder);
        }
        if (is_link($folder) && !@unlink($folder)) {
            return [$folder];
        }
        if (!self::noLinkOnTheWay($folder)) {
            return [$folder];
        }
        $root = $this->folder();
        if ((!is_dir($root) && !wp_mkdir_p($root)) || !self::guard($root)) {
            return [$root . '/.htaccess', ...(is_dir($folder) ? self::removeExcept($folder, '', []) : [])];
        }
        $staged = [];
        $left = [];
        foreach ($files as $path => $content) {
            $target = $folder . '/' . $path;
            // Only folders of its own on the way: a link put there by other means is not followed (PLAN 1001).
            if (!self::noLinkOnTheWay(\dirname($target))) {
                $left[] = $target;
                continue;
            }
            if (is_file($target) && !is_link($target)) {
                continue;
            }
            $aside = \dirname($target) . '/.' . basename($target) . '.' . bin2hex(random_bytes(6)) . '.tmp';
            if ((!is_dir(\dirname($target)) && !wp_mkdir_p(\dirname($target))) || @file_put_contents($aside, $content) !== \strlen($content)) {
                @unlink($aside);
                $left[] = $target;
                continue;
            }
            $staged[$aside] = $target;
        }
        if ($left !== []) {
            foreach (array_keys($staged) as $aside) {
                @unlink($aside);
            }
        } else {
            foreach ($staged as $aside => $target) {
                if (!@rename($aside, $target)) {
                    @unlink($aside);
                    $left[] = $target;
                }
            }
        }

        return [...$left, ...self::removeExcept($folder, '', $files)];
    }

    /**
     * Removes what is in the folder but not among the files, folders left empty included.
     *
     * @param array<string, string> $files path in the folder → content
     *
     * @return list<string> what could not be removed, or could not be looked at: a folder PHP may not list, or may
     *                      list but not look into (PLAN 979, 985, 989)
     */
    private static function removeExcept(string $folder, string $prefix, array $files): array
    {
        $names = @scandir($folder);
        if ($names === false) {
            return [$folder];
        }
        $names = array_values(array_diff($names, ['.', '..']));
        foreach ($names as $name) {
            if (@lstat($folder . '/' . $name) === false) {
                return [$folder];
            }
        }
        $left = [];
        foreach ($names as $name) {
            $path = $folder . '/' . $name;
            if (is_dir($path) && !is_link($path)) {
                array_push($left, ...self::removeExcept($path, $prefix . $name . '/', $files));
                @rmdir($path); // only when nothing is left in it
                continue;
            }
            if (!isset($files[$prefix . $name]) && !@unlink($path)) {
                $left[] = $path;
            }
        }

        return $left;
    }

    /**
     * Removes the folder and everything in it.
     *
     * @return list<string> what could not be removed
     */
    private static function remove(string $folder): array
    {
        if (is_link($folder) || is_file($folder)) {
            return @unlink($folder) ? [] : [$folder];
        }
        if (!is_dir($folder)) {
            return [];
        }
        $left = self::removeExcept($folder, '', []);
        clearstatcache();
        if ($left === [] && !@rmdir($folder) && file_exists($folder)) {
            $left[] = $folder;
        }

        return $left;
    }

    /**
     * Runs the work holding the lock, and only holding it: without it nothing is changed and the answer is null
     * (PLAN 987). Who changes the folder runs one at a time; the work is handed the lock, which says whether the
     * plugin's files are switched off.
     *
     * @template T
     *
     * @param \Closure(resource): T $work
     *
     * @return T|null
     */
    private function locked(\Closure $work): mixed
    {
        $file = self::lockFile();
        $handle = is_dir(\dirname($file)) || wp_mkdir_p(\dirname($file)) ? @fopen($file, 'c+') : false;
        if ($handle === false || !flock($handle, \LOCK_EX)) {
            if ($handle !== false) {
                fclose($handle);
            }

            return null;
        }
        try {
            return $work($handle);
        } finally {
            flock($handle, \LOCK_UN);
            fclose($handle);
        }
    }

    /** Whether no part of the path under the uploads is a link: each is a real folder, or not there yet. */
    private static function noLinkOnTheWay(string $path): bool
    {
        $base = wp_upload_dir(null, false)['basedir'];
        $step = $base;
        foreach (explode('/', trim(substr($path, \strlen($base)), '/')) as $part) {
            $step .= '/' . $part;
            if (is_link($step)) {
                return false;
            }
        }

        return true;
    }

    private static function lockFile(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/' . self::LOCK_FILE;
    }

    /**
     * Whether writing is not allowed: only an "on" in the lock allows it, so a lock left empty or half written (a
     * full disk) says off (PLAN 999).
     *
     * @param resource $lock
     */
    private static function isOff($lock): bool
    {
        rewind($lock);

        return stream_get_contents($lock) !== 'on';
    }

    /**
     * Writes "on" or "off" in the lock; whether it took.
     *
     * @param resource $lock
     */
    private static function say($lock, string $word): bool
    {
        return ftruncate($lock, 0) && rewind($lock) && fwrite($lock, $word) === \strlen($word) && fflush($lock);
    }

    /**
     * @param list<string> $left
     *
     * @return list<string>
     */
    private function report(array $left): array
    {
        if ($left !== []) {
            $this->logger?->error('The extension files {paths} could not be made right: the web server may serve what it should not, or miss what it should. Site Health names them; let PHP write there.', ['paths' => implode(', ', $left)]);
        }

        return $left;
    }
}
