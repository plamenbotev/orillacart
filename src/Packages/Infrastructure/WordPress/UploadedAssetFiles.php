<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\AssetFiles;
use OrillaCart\Shared\Lifecycle\LifecycleListener;

/**
 * An extension's assets under the site's uploads folder (`uploads/orillacart/extensions/<extension>/`), which
 * the web server serves as any upload; on a network each site has its own uploads. A file is written as
 * `<name>-<hash>.<ext>`, so its URL changes with its content and may be cached for long; writing a new one
 * removes the older of the same name. The folder has an `.htaccess` that lets Apache serve only such files, as
 * files with no handler, and refuses every other. What is there is only what the running extensions printed, so
 * it can always be written again: the folder goes when the plugin is switched off, updated or deleted, as the
 * files of an extension go when it stops running other files (PLAN 967).
 */
final readonly class UploadedAssetFiles implements AssetFiles, LifecycleListener
{
    private const string FOLDER = 'orillacart/extensions';
    /** The folder of the web server probe: an extension id begins with a letter, so none has it. */
    private const string PROBE_FOLDER = '0probe';
    private const string PROBE = 'orillacart extension files probe';
    private const string CHECK_TRANSIENT = 'orillacart_extension_files_check';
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
        <FilesMatch "^[a-z0-9_-]+(\.(min|[0-9]+))*-[0-9a-f]{12}\.(js|css|svg)$">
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
            </IfModule>
        </FilesMatch>
        <FilesMatch "\.svg$">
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

    public function publish(string $extension, string $name, string $content): string
    {
        $uploads = wp_upload_dir(null, false);
        $hash = substr(hash('xxh128', $content), 0, 12);
        $dot = strrpos($name, '.');
        $base = $dot === false ? $name : substr($name, 0, $dot);
        $suffix = $dot === false ? '' : substr($name, $dot);
        $relative = self::FOLDER . '/' . $extension . '/' . $base . '-' . $hash . $suffix;
        $path = $uploads['basedir'] . '/' . $relative;
        if (!is_file($path)) {
            $folder = \dirname($path);
            if (!is_dir($folder)) {
                wp_mkdir_p($folder);
            }
            self::guard($uploads['basedir'] . '/' . self::FOLDER);
            $older = glob($folder . '/' . basename($base) . '-*' . $suffix);
            foreach ($older === false ? [] : $older as $old) {
                if (self::isVersionOf(basename($old), basename($base), $suffix)) {
                    @unlink($old);
                }
            }
            file_put_contents($path, $content, \LOCK_EX);
        }

        return $uploads['baseurl'] . '/' . $relative;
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
        $probes = $folder . '/' . self::PROBE_FOLDER;
        if (!is_dir($probes) && !wp_mkdir_p($probes)) {
            return ['refuses' => null, 'headers' => null, 'rule' => $rule];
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
        set_transient(self::CHECK_TRANSIENT, ['refuses' => $refuses, 'headers' => $headers], DAY_IN_SECONDS);

        return ['refuses' => $refuses, 'headers' => $headers, 'rule' => $rule];
    }

    /**
     * The same rules for nginx, which reads no `.htaccess`: in the folder, only the files the shop writes, with
     * their headers; nothing else, and no PHP (a `^~` location is not handed to the PHP location).
     */
    public static function nginxRule(string $path): string
    {
        $quoted = preg_quote($path);
        $name = '[a-z0-9_]+/(?:[a-z0-9_-]+/)*[a-z0-9_-]+(\\.(min|[0-9]+))*-[0-9a-f]{12}';

        return <<<NGINX
            location ^~ {$path}/ {
                location ~ "^{$quoted}/{$name}\\.(js|css)$" {
                    allow all;
                    add_header X-Content-Type-Options "nosniff" always;
                }
                location ~ "^{$quoted}/{$name}\\.svg$" {
                    allow all;
                    add_header X-Content-Type-Options "nosniff" always;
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

    /** Writes the folder's `.htaccess` when it is missing or not the shop's as it is now. */
    public static function guard(string $folder): void
    {
        $file = $folder . '/.htaccess';
        if (is_dir($folder) && (!is_file($file) || file_get_contents($file) !== self::HTACCESS)) {
            file_put_contents($file, self::HTACCESS, \LOCK_EX);
        }
    }

    /**
     * Whether a file is a written version of the named asset: `<base>-<12 hex>.<ext>` exactly, so `a-b-<hash>.js`
     * is not a version of `a.js`.
     */
    public static function isVersionOf(string $file, string $base, string $suffix): bool
    {
        return preg_match('/^' . preg_quote($base, '/') . '-[0-9a-f]{12}' . preg_quote($suffix, '/') . '$/D', $file) === 1;
    }

    public function forget(string $extension): void
    {
        self::remove(wp_upload_dir(null, false)['basedir'] . '/' . self::FOLDER . '/' . $extension);
    }

    public function activate(): void {}

    /** A new version may write the files otherwise (an SVG checked anew): the pages publish them again. */
    public function upgrade(?string $fromVersion): void
    {
        self::remove(wp_upload_dir(null, false)['basedir'] . '/' . self::FOLDER);
    }

    /** Off, the plugin serves nothing: neither do the files it wrote. */
    public function deactivate(): void
    {
        self::remove(wp_upload_dir(null, false)['basedir'] . '/' . self::FOLDER);
    }

    public function uninstall(): void
    {
        self::remove(wp_upload_dir(null, false)['basedir'] . '/' . self::FOLDER);
    }

    private static function remove(string $folder): void
    {
        if (!is_dir($folder) || is_link($folder)) {
            return;
        }
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo) {
                $file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
            }
        }
        @rmdir($folder);
    }
}
