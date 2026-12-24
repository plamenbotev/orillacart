<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

if (PHP_VERSION_ID < 80500) {
    return;
}

// Another copy of the shop runs from another folder: the data is its own, and its libraries are loaded already.
if (class_exists(\OrillaCart\Platform\WordPress\Plugin::class, false)
    && !str_starts_with((string) new \ReflectionClass(\OrillaCart\Platform\WordPress\Plugin::class)->getFileName(), __DIR__ . DIRECTORY_SEPARATOR)) {
    return;
}

// The release's libraries are renamed (PHP-Scoper): its loader also gives the polyfills' functions, such as mb_*,
// their global names for hosts without the extension. A development checkout has the plain one only.
require file_exists(__DIR__ . '/vendor/scoper-autoload.php') ? __DIR__ . '/vendor/scoper-autoload.php' : __DIR__ . '/vendor/autoload.php';

\OrillaCart\Platform\WordPress\Plugin::uninstall(__DIR__ . '/orillacart.php');
