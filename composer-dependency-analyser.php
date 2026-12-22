<?php

declare(strict_types=1);

/**
 * Which libraries the plugin's code uses against which composer.json names: a library used but not named
 * (it came with another), named but not used, or needed by what ships but named for development only.
 * `vendor/bin/composer-dependency-analyser`, as bin/check and CI run it.
 */

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

// The companions the repository carries load by their own loader, not Composer's (design 81).
require_once __DIR__ . '/vendor/autoload.php';
OrillaCart\Platform\Companion\Companions::inSource(__DIR__);

$configuration = new Configuration()
    // What ships besides src/ and migrations/: the companions ship too, in plugins of their own.
    ->addPathToScan(__DIR__ . '/companions/orillacart-extensions/src', isDev: false)
    ->addPathToScan(__DIR__ . '/companions/orillacart-extensions/config', isDev: false)
    ->addPathToScan(__DIR__ . '/companions/orillacart-extensions/migrations', isDev: false)
    ->addPathToScan(__DIR__ . '/config', isDev: false)
    ->addPathToScan(__DIR__ . '/orillacart.php', isDev: false)
    ->addPathToScan(__DIR__ . '/uninstall.php', isDev: false)
    ->addPathToScan(__DIR__ . '/network.php', isDev: false)
    // WordPress's classes, and those of what a site may run beside it (WP-CLI, HyperDB, LudicrousDB), come with
    // the site, not with Composer; GdImage and Transliterator are used only where the extension is there.
    ->ignoreUnknownClassesRegex('~^(WP_|wpdb$|hyperdb$|LudicrousDB$|WpOrg\\\\|mysqli|GdImage$|Transliterator$|Factory$)~')
    // The container's configurator functions are loaded by its loader, not by the autoloader.
    ->ignoreUnknownFunctionsRegex('~^(WP_CLI|Symfony\\\\Component\\\\DependencyInjection\\\\Loader\\\\Configurator)\\\\~')
    // PHP's extensions are left out: the analyser sees only those the PHP it runs on has loaded, so the same
    // code passed on one machine and failed on another. Which the plugin needs is the Status screen's to say.
    ->disableExtensionsAnalysis()
    // Not named in the code: the serializer reads properties through property-access, and property-info's
    // PhpStanExtractor reads doc types through these two.
    ->ignoreErrorsOnPackages(
        ['symfony/property-access', 'phpstan/phpdoc-parser', 'phpdocumentor/type-resolver'],
        [ErrorType::UNUSED_DEPENDENCY],
    );

// Stand-ins for PHP's intl, which a shop's PHP may lack: HeldEmail calls \Normalizer and idn_to_ascii(). Where intl
// is loaded those calls are intl's, and the analyser takes the stand-ins for unused (CI); where it is not, they are
// used. So only where intl is loaded, or the analyser would report an ignore that never applied.
if (extension_loaded('intl')) {
    $configuration->ignoreErrorsOnPackages(
        ['symfony/polyfill-intl-idn', 'symfony/polyfill-intl-normalizer'],
        [ErrorType::UNUSED_DEPENDENCY],
    );
}

return $configuration;
