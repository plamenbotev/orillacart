<?php

declare(strict_types=1);

/**
 * Which libraries OrillaCart Extensions uses against which its own composer.json names (the shop's file of this name
 * says more). The shop's public classes come with the shop, WordPress's with the site.
 */

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;

return new Configuration()
    ->addPathToScan(__DIR__ . '/config', isDev: false)
    ->addPathToScan(__DIR__ . '/orillacart-extensions.php', isDev: false)
    ->ignoreUnknownClassesRegex('~^(OrillaCart\\\\|WP$|WP_|wpdb$|WpOrg\\\\)~')
    ->ignoreUnknownFunctionsRegex('~^(WP_CLI|Symfony\\\\Component\\\\DependencyInjection\\\\Loader\\\\Configurator)\\\\~')
    ->disableExtensionsAnalysis();
