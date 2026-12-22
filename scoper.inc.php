<?php

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;
use OrillaCart\Shared\Container\PluginClasses;

/*
 * Moves every bundled library under OrillaCart\Vendor so other plugins' copies of Symfony,
 * Doctrine or PSR packages cannot collide with ours. Run by bin/build from the staging copy.
 */

/** @return list<string> */
$wordpressExcludes = static function (string $kind): array {
    $file = __DIR__ . '/vendor/sniccowp/php-scoper-wordpress-excludes/generated/exclude-wordpress-' . $kind . '.json';
    $names = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

    return array_values(array_filter((array) $names, 'is_string'));
};

// The prefix has one owner, which the plugin reads to tell its own classes from the libraries'.
require_once __DIR__ . '/src/Shared/Container/PluginClasses.php';

/** @var array{php_excluded: list<string>, data: list<string>} $vendorFiles */
$vendorFiles = require __DIR__ . '/bin/vendor-files.php';

// A library's own classes named in text its code writes ("\Twig\Extension\…", "\\Symfony\\Component\\…"): prefix every
// "\Library\" (or "\\Library\\" in double quotes) not already preceded by a namespace part, with its own backslashes.
$prefixNamedInText = static fn(string $library, string $prefix, string $contents): string => (string) preg_replace_callback(
    '/(?<![A-Za-z0-9_\\\\])(\\\\{1,2})' . $library . '(?=\\\\{1,2}[A-Z])/',
    static fn(array $match): string => $match[1] . str_replace('\\', $match[1], $prefix) . $match[1] . $library,
    $contents,
);

return [
    'prefix' => rtrim(PluginClasses::LIBRARIES, '\\'),

    'finders' => [
        // The companions staged with the core (design 81) are prefixed with it: they use the same libraries.
        Finder::create()->files()->in(['src', 'config', 'migrations', 'generated', ...(is_dir('companions') ? ['companions'] : [])])->name('*.php'),
        // The libraries' files by allowlist (bin/vendor-files.php): their PHP, and the data files they read.
        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->in('vendor')
            ->name('*.php')
            ->notPath($vendorFiles['php_excluded']),
        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->in('vendor')
            ->path($vendorFiles['data']),
        Finder::create()->append(['orillacart.php', 'network.php', 'uninstall.php']),
    ],

    // Global files that reference only the plugin and WordPress: copied as they are, not wrapped in the prefix namespace.
    // Absolute paths: relative ones resolve against this config file, not the staging copy being scoped.
    'exclude-files' => array_map(
        static fn(string $file): string => getcwd() . '/' . $file,
        [
            'orillacart.php', 'network.php', 'uninstall.php', 'generated/container.php',
            // A companion's plugin file, manifest and uninstall.php, and the loaders of the containers compiled with it.
            ...(glob('companions/*/orillacart-*.php') ?: []),
            ...(glob('companions/*/uninstall.php') ?: []),
            ...(glob('companions/*/generated/*/container.php') ?: []),
        ],
    ),

    // The plugin's own code keeps its namespace; only libraries move under OrillaCart\Vendor.
    // DeepClone: symfony/polyfill-deepclone's stand-ins for the deepclone extension's classes, which Symfony's
    // VarExporter catches by their global names, as it calls the functions below.
    'exclude-namespaces' => ['/^OrillaCart(?!\\\\Vendor)(\\\\|$)/i', '/^DeepClone$/'],

    // WordPress is global and shared with every other plugin, so it is never prefixed.
    'exclude-classes' => [
        ...$wordpressExcludes('classes'),
        ...$wordpressExcludes('interfaces'),
        ...$wordpressExcludes('traits'),
        'WP_CLI',
    ],
    'exclude-functions' => [
        ...$wordpressExcludes('functions'),
        // Polylang's, which the shop looks for by name (design 51).
        'pll_languages_list', 'pll_default_language', 'pll_current_language', 'pll_get_post_language',
        'pll_get_post_translations', 'pll_get_term_translations',
    ],
    'exclude-constants' => [
        ...$wordpressExcludes('constants'),
        'ABSPATH', 'WPINC', 'WP_DEBUG', 'WP_CLI', 'WP_UNINSTALL_PLUGIN',
        'DB_HOST', 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'DB_CHARSET', 'DB_COLLATE',
        // The shop's own, the ones a site sets in wp-config.php too: defined('ORILLACART_TRUSTED_PROXIES') must ask
        // for that name, not a prefixed one nobody defines.
        '/^ORILLACART_[A-Z0-9_]+$/',
        // WordPress' and caching plugins', which no stub lists.
        'DISABLE_WP_CRON', 'DONOTCACHEPAGE',
        // WPML's, by which the shop knows it is there.
        'ICL_SITEPRESS_VERSION', 'WPML_ST_VERSION',
        // symfony/polyfill-deepclone's, as the extension names them.
        'DEEPCLONE_HYDRATE_CALL_HOOKS', 'DEEPCLONE_HYDRATE_NO_LAZY_INIT', 'DEEPCLONE_HYDRATE_PRESERVE_REFS',
    ],

    'patchers' => [
        // Libraries name classes and class constants in plain strings: defined('Doctrine\ORM\...::FETCH_' . $mode)
        // in Doctrine's mapping drivers, 'Doctrine\ORM\Query\TokenType::T_' in the DQL lexer, an interface name the
        // validator compares with. PHP-Scoper leaves strings with "::" or used as values alone, so entities and
        // DQL queries fail. Prefix every string literal that is nothing but a library class name, with an optional
        // "::CONSTANT" part; messages that mention a class contain spaces and stay as they are.
        static function (string $filePath, string $prefix, string $contents): string {
            if (str_contains($filePath, '/composer/')) {
                return $contents;
            }

            // Keep the string's own separator: single backslashes, or escaped ones inside double quotes.
            return (string) preg_replace_callback(
                "/(['\"])((?:Doctrine|Symfony|Psr|Twig|Nyholm|phpDocumentor|PHPStan|Dompdf|FontLib|Svg|Masterminds|Sabberworm)(?:\\\\{1,2}[A-Za-z_][A-Za-z0-9_]*)+(?:::[A-Za-z_]*)?)\\1/",
                static function (array $match) use ($prefix): string {
                    $separator = str_contains($match[2], '\\\\') ? '\\\\' : '\\';

                    return $match[1] . str_replace('\\', $separator, $prefix) . $separator . $match[2] . $match[1];
                },
                $contents,
            );
        },
        // Twig's compiler writes PHP that names its own classes inside longer strings, such as
        // '$this->env->hasExtension(\Twig\Extension\SandboxExtension::class)' in a sandboxed call; those strings are
        // neither class names alone nor code PHP-Scoper reads, so templates would name the unprefixed classes.
        // Prefix every "\Twig\" (or "\\Twig\\" in double quotes) not already preceded by a namespace part.
        static function (string $filePath, string $prefix, string $contents) use ($prefixNamedInText): string {
            if (!str_contains($filePath, '/twig/twig/src/')) {
                return $contents;
            }

            return $prefixNamedInText('Twig', $prefix, $contents);
        },
        // Symfony writes the code of a lazy service's proxy, and parts of the container, from templates that name its
        // own classes in text ('use \\Symfony\\Component\\VarExporter\\Internal\\LazyDecoratorTrait'). The release's
        // container is written before the prefix is added, but a site with companions writes its own as it runs (design 81):
        // prefix every "\Symfony\" in those two files, as for Twig.
        static function (string $filePath, string $prefix, string $contents) use ($prefixNamedInText): string {
            if (!str_ends_with($filePath, '/symfony/var-exporter/ProxyHelper.php') && !str_ends_with($filePath, '/symfony/dependency-injection/Dumper/PhpDumper.php')) {
                return $contents;
            }

            return $prefixNamedInText('Symfony', $prefix, $contents);
        },
        // dompdf and its font library build class names in strings with a part filled in: "Dompdf\\FrameDecorator\\$decorator",
        // '\\Dompdf\\Positioner\\' . $type, "FontLib\\Table\\Type\\$name". Prefix the namespace those strings start with,
        // with the string's own backslashes.
        static function (string $filePath, string $prefix, string $contents): string {
            if (!str_contains($filePath, '/dompdf/')) {
                return $contents;
            }

            return (string) preg_replace_callback(
                '/([\'"])((?:\\\\){0,2})(Dompdf|FontLib)((?:\\\\){1,2})(?=[A-Za-z_${\'"])/',
                static fn(array $match): string => $match[1] . $match[2] . str_replace('\\', $match[4], $prefix) . $match[4] . $match[3] . $match[4],
                $contents,
            );
        },
        // php-font-lib names a font's class relative to its own namespace ("TrueType\\File"), then puts "FontLib\\"
        // before it; PHP-Scoper takes the relative name for a whole one and prefixes it. Put it back.
        static function (string $filePath, string $prefix, string $contents): string {
            if (!str_ends_with($filePath, '/php-font-lib/src/FontLib/Font.php')) {
                return $contents;
            }

            return (string) preg_replace('/"' . preg_quote(str_replace('\\', '\\\\', $prefix), '/') . '\\\\\\\\((?:TrueType|OpenType|WOFF|EOT)\\\\\\\\)/', '"$1', $contents);
        },
        // php-font-lib reads a font's type from its class's second name part (FontLib\TrueType\File), which the
        // prefix moves: take the part before the class instead.
        static function (string $filePath, string $prefix, string $contents): string {
            if (!str_ends_with($filePath, '/php-font-lib/src/FontLib/TrueType/File.php')) {
                return $contents;
            }

            return str_replace('return $class_parts[1];', 'return $class_parts[\count($class_parts) - 2];', $contents);
        },
        // Libraries probe optional PHP extensions with function_exists('iconv'); PHP-Scoper prefixes those names,
        // so the probe always fails. Put the global names back.
        static function (string $filePath, string $prefix, string $contents): string {
            $functions = ['iconv', 'gzdeflate', 'shell_exec', 'proc_open', 'pcntl_signal', 'imagecreatefromstring', 'token_get_all'];
            $prefixes = preg_quote($prefix, '/') . '|' . preg_quote(str_replace('\\', '\\\\', $prefix), '/');

            return (string) preg_replace(
                '/([\'"])(?:' . $prefixes . ')\\\\{1,2}(' . implode('|', $functions) . ')\1/',
                '$1$2$1',
                $contents,
            );
        },
        // Escapes alone in single quotes, such as '\\r\\n' (a CSS line break the CSS parser looks for), look like a
        // namespaced name to PHP-Scoper, which prefixes it. No class name is only one-letter parts: put them back.
        static function (string $filePath, string $prefix, string $contents): string {
            return (string) preg_replace_callback(
                "/'" . preg_quote($prefix, '/') . '((?:\\\\[a-z])+)' . "'/",
                static fn(array $match): string => "'" . str_replace('\\', '\\\\', $match[1]) . "'",
                $contents,
            );
        },
        // Regex replacement strings such as 'e\1es' or '_\\0' look like namespaced names to PHP-Scoper, which
        // prefixes them. A class name never holds a backslash followed by a digit, so any prefixed literal whose
        // original had one is put back as it was.
        static function (string $filePath, string $prefix, string $contents): string {
            // Only files where a prefixed literal goes on with a lower-case letter or "_", which no class name does.
            $suspect = '/[\'"]' . preg_quote($prefix, '/') . '\\\\{1,2}[a-z_]/';
            $suspectEscaped = '/[\'"]' . preg_quote(str_replace('\\', '\\\\', $prefix), '/') . '\\\\{1,2}[a-z_]/';
            if (!is_file($filePath) || (preg_match($suspect, $contents) !== 1 && preg_match($suspectEscaped, $contents) !== 1)) {
                return $contents;
            }
            $original = (string) file_get_contents($filePath);
            if (preg_match('/[\'"][^\'"]*\\\\[0-9]/', $original) !== 1) {
                return $contents;
            }

            $literals = static fn(string $code): array => array_values(array_filter(
                token_get_all($code),
                static fn(mixed $token): bool => is_array($token) && $token[0] === T_CONSTANT_ENCAPSED_STRING,
            ));
            $before = $literals($original);
            $after = $literals($contents);
            // PHP-Scoper adds a literal of its own where code asks function_exists('name'): the prefixed name,
            // right after the plain one. It stands for no literal of the original, so it is left out of the match.
            $added = static fn(int $index): bool => $index > 0 && in_array(
                $after[$index][1],
                ["'" . $prefix . '\\' . trim($after[$index - 1][1], '\'"') . "'", "'" . str_replace('\\', '\\\\', $prefix . '\\') . trim($after[$index - 1][1], '\'"') . "'"],
                true,
            );
            $after = array_values(array_filter($after, static fn(int $index): bool => !$added($index), ARRAY_FILTER_USE_KEY));
            if (count($before) !== count($after)) {
                throw new RuntimeException("Cannot match the string literals of {$filePath} before and after prefixing.");
            }

            $restore = [];
            foreach ($after as $index => $token) {
                $prefixed = str_contains($token[1], $prefix . '\\') || str_contains($token[1], str_replace('\\', '\\\\', $prefix));
                if ($prefixed && preg_match('/\\\\[0-9]/', $before[$index][1]) === 1) {
                    $restore[$token[2]][$token[1]] = $before[$index][1];
                }
            }
            if ($restore === []) {
                return $contents;
            }

            $lines = explode("\n", $contents);
            foreach ($restore as $line => $replacements) {
                $lines[$line - 1] = strtr($lines[$line - 1], $replacements);
            }

            return implode("\n", $lines);
        },
        // Twig writes PHP for each template with its own class names in strings ("use Twig\\Environment;",
        // '\Twig\Extension\CoreExtension::captureOutput(' for macros), which PHP-Scoper does not rewrite; point
        // them at the prefixed classes. Code never names a class that way outside a string literal, so every
        // Twig source file is safe to rewrite.
        static function (string $filePath, string $prefix, string $contents): string {
            if (!str_contains($filePath, 'twig/twig/src/')) {
                return $contents;
            }
            // Escaped separators, in double quotes and as PHP-Scoper prints some single-quoted ones: Twig\\Environment.
            $escapedPrefix = str_replace('\\', '\\\\', $prefix) . '\\\\';
            $contents = (string) preg_replace_callback(
                '/(?<![A-Za-z])(?<!Vendor\\\\\\\\)Twig\\\\\\\\/',
                static fn(array $match): string => $escapedPrefix . $match[0],
                $contents,
            );

            // A single separator right after the opening quote: '\Twig\Extension\CoreExtension::captureOutput('.
            return (string) preg_replace_callback(
                '/(?<=[\'"])\\\\Twig\\\\(?=[A-Z])/',
                static fn(array $match): string => '\\' . $prefix . $match[0],
                $contents,
            );
        },
    ],

    'expose-global-constants' => false,
    'expose-global-classes' => false,
    'expose-global-functions' => false,
    // Symfony's deprecation-contracts declares trigger_deprecation() globally and Twig, Symfony and Doctrine call it
    // unqualified from their namespaces, which PHP resolves to the global name. Prefixed, the declaration moves to
    // OrillaCart\Vendor and the calls find nothing: the first deprecation a library notices is a fatal error.
    // Exposing it keeps the declaration prefixed and has scoper-autoload.php declare the global name as an alias
    // when no other plugin's copy did.
    // So does symfony/polyfill-deepclone with deepclone_to_array() and deepclone_from_array(), which VarExporter calls
    // by their global names, as the deepclone extension names them.
    'expose-functions' => ['trigger_deprecation', 'deepclone_to_array', 'deepclone_from_array'],
];
