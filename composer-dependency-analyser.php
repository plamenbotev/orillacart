<?php

declare(strict_types=1);

/**
 * Which libraries the plugin's code uses against which composer.json names: a library used but not named
 * (it came with another), named but not used, or needed by what ships but named for development only.
 * `vendor/bin/composer-dependency-analyser`, as bin/check and CI run it.
 */

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

return (new Configuration())
    // What ships besides src/ and migrations/.
    ->addPathToScan(__DIR__ . '/config', isDev: false)
    ->addPathToScan(__DIR__ . '/orillacart.php', isDev: false)
    ->addPathToScan(__DIR__ . '/uninstall.php', isDev: false)
    ->addPathToScan(__DIR__ . '/network.php', isDev: false)
    // WordPress's classes, and those of what a site may run beside it (WP-CLI, HyperDB, LudicrousDB), come with
    // the site, not with Composer; GdImage and Transliterator are used only where the extension is there.
    ->ignoreUnknownClassesRegex('~^(WP_|wpdb$|hyperdb$|LudicrousDB$|WpOrg\\\\|mysqli|GdImage$|Transliterator$|Factory$)~')
    // The container's configurator functions are loaded by its loader, not by the autoloader.
    ->ignoreUnknownFunctionsRegex('~^(WP_CLI|Symfony\\\\Component\\\\DependencyInjection\\\\Loader\\\\Configurator)\\\\~')
    // The extensions are WordPress's own requirements or optional here: the Status screen says which are missing.
    ->ignoreErrorsOnExtensions([
        'ext-ctype', 'ext-curl', 'ext-dom', 'ext-exif', 'ext-fileinfo', 'ext-filter', 'ext-libxml', 'ext-mbstring',
        'ext-openssl', 'ext-pcntl', 'ext-simplexml', 'ext-sodium', 'ext-tokenizer', 'ext-zip', 'ext-zlib',
    ], [ErrorType::SHADOW_DEPENDENCY])
    // Not named in the code: the serializer reads properties through property-access, and property-info's
    // PhpStanExtractor reads doc types through these two.
    ->ignoreErrorsOnPackages(
        ['symfony/property-access', 'phpstan/phpdoc-parser', 'phpdocumentor/type-resolver'],
        [ErrorType::UNUSED_DEPENDENCY],
    );
