<?php

/**
 * Plugin Name: Acme Bookings for OrillaCart
 * Description: A starter plugin: appointments customers book with their orders. Copy it and make it yours.
 * Version: 1.0.0
 * Requires at least: 6.9
 * Requires PHP: 8.5
 * Requires Plugins: orillacart
 * Text Domain: acme-bookings
 * License: GPL-2.0-or-later
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

// The shop calls it once a request, when it first needs what plugins register; without the shop nothing runs.
add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry): void {
    Acme\Bookings\Plugin::register($registry, __FILE__);
});
