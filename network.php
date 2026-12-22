<?php

declare(strict_types=1);

/*
 * The network's side of updates, for a network whose main site does not run the shop. The plugin "Network Updates for
 * OrillaCart" (companions/orillacart-network) loads it: a plugin of its own, since WordPress takes one plugin of a folder for
 * the folder's, the first when it installs a zip and the last when another plugin requires it (PLAN 1317).
 */

defined('ABSPATH') || exit;

if (PHP_VERSION_ID < 80500 || !is_multisite()) {
    return;
}

// The same version as orillacart.php; a test keeps them together.
defined('ORILLACART_VERSION') || define('ORILLACART_VERSION', '2.0.0-dev');

require_once file_exists(__DIR__ . '/vendor/scoper-autoload.php') ? __DIR__ . '/vendor/scoper-autoload.php' : __DIR__ . '/vendor/autoload.php';

// Only the network's side of updates: the shop itself does not run on the main site for it.
\OrillaCart\Platform\WordPress\Upgrades\NetworkControl::boot(__DIR__ . '/orillacart.php', ORILLACART_VERSION);
