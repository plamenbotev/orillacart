<?php

/**
 * Plugin Name:       Network Updates for OrillaCart
 * Description:       Brings a network's OrillaCart shops up to date after an update and shows how it goes in the network admin, also when the main site does not run the shop. Not needed when OrillaCart is on for the whole network.
 * Version:           2.0.0-dev
 * Requires at least: 6.7
 * Requires PHP:      8.5
 * Network:           true
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// The shop has the code, so the two are always of one version. It is on for some sites only: WordPress cannot require it here.
if (is_file(WP_PLUGIN_DIR . '/orillacart/network.php')) {
    require_once WP_PLUGIN_DIR . '/orillacart/network.php';
}
