<?php

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

/*
 * Moves the libraries OrillaCart Extensions bundles under OrillaCartExtensions\Vendor, so that they meet neither the
 * shop's copies nor another plugin's. Run by the shop's bin/build from this plugin's staging copy, whose shop it is given
 * in ORILLACART_STAGE: the lists of WordPress's names are the shop's development packages.
 */

/** @return list<string> */
$wordpressExcludes = static function (string $kind): array {
    $file = dirname(__DIR__, 2) . '/vendor/sniccowp/php-scoper-wordpress-excludes/generated/exclude-wordpress-' . $kind . '.json';
    $names = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    return array_values(array_filter((array) $names, 'is_string'));
};
/** @var array{php_excluded: list<string>, data: list<string>} $vendorFiles */
$vendorFiles = require dirname(__DIR__, 2) . '/bin/vendor-files.php';

return [
    'prefix' => 'OrillaCartExtensions\Vendor',
    'finders' => [
        Finder::create()->files()->in(['src', 'config', 'generated'])->name('*.php'),
        // Lists its PHP reads as data (config/frame.json).
        Finder::create()->files()->in('config')->name('*.json'),
        Finder::create()->files()->ignoreVCS(true)->in('vendor')->name('*.php')->notPath($vendorFiles['php_excluded']),
        Finder::create()->files()->ignoreVCS(true)->in('vendor')->path($vendorFiles['data']),
        Finder::create()->append(['orillacart-extensions.php', 'uninstall.php']),
    ],
    // Global files that name only the plugin, the shop's public API and WordPress: copied as they are.
    'exclude-files' => array_map(static fn(string $file): string => getcwd() . '/' . $file, ['orillacart-extensions.php', 'uninstall.php']),
    // Its own code and the shop's public API keep their names; only libraries move.
    'exclude-namespaces' => ['/^OrillaCartExtensions(?!\\\\Vendor)(\\\\|$)/i', '/^OrillaCart(\\\\|$)/i', '/^WP_CLI(\\\\|$)/'],
    'exclude-classes' => [...$wordpressExcludes('classes'), ...$wordpressExcludes('interfaces'), ...$wordpressExcludes('traits'), 'WP_CLI'],
    'exclude-functions' => $wordpressExcludes('functions'),
    'exclude-constants' => [...$wordpressExcludes('constants'), 'ABSPATH', 'WPINC', 'WP_DEBUG', 'WP_CLI', 'WP_UNINSTALL_PLUGIN', '/^ORILLACART_[A-Z0-9_]+$/'],
    'patchers' => [
        // Code a library writes as text ("namespace Symfony\Component\…" in a heredoc), which PHP-Scoper leaves as it is.
        static fn(string $filePath, string $prefix, string $contents): string => (string) preg_replace('/^namespace (?=(?:Symfony|Psr)\\\\)/m', 'namespace ' . addcslashes($prefix, '\\') . '\\\\', $contents),
        // Names a library's class in a string of its own, such as a service's id in the compiled container, as the shop's
        // release does (its scoper.inc.php): PHP-Scoper leaves a string used as a value alone.
        static function (string $filePath, string $prefix, string $contents): string {
            if (str_contains($filePath, '/composer/')) {
                return $contents;
            }

            return (string) preg_replace_callback(
                "/(['\"])((?:Symfony|Psr)(?:\\\\{1,2}[A-Za-z_][A-Za-z0-9_]*)+(?:::[A-Za-z_]*)?)\\1/",
                static function (array $match) use ($prefix): string {
                    $separator = str_contains($match[2], '\\\\') ? '\\\\' : '\\';

                    return $match[1] . str_replace('\\', $separator, $prefix) . $separator . $match[2] . $match[1];
                },
                $contents,
            );
        },
    ],
    'expose-global-constants' => false,
    'expose-global-classes' => false,
    'expose-global-functions' => false,
    // As in the shop's release: libraries call it by its global name.
    'expose-functions' => ['trigger_deprecation'],
];
