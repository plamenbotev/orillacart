<?php

/**
 * Plugin Name:       OrillaCart Extensions
 * Description:       Extensions for OrillaCart, written in its script language: shipping methods, slots, columns, jobs, screens and more, made in the shop's admin.
 * Version:           2.0.0-dev
 * Requires at least: 6.7
 * Requires PHP:      8.5
 * Requires Plugins:  orillacart
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       orillacart-extensions
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

// In the source tree: its classes from this folder, wherever WordPress has it. A release has them in vendor/.
$classes = static function (string $class): void {
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen('OrillaCartExtensions\\'))) . '.php';
    if (str_starts_with($class, 'OrillaCartExtensions\\') && is_file($file)) {
        require $file;
    }
};

// The shop calls it once a request for each site, when it first needs what plugins register; without the shop nothing runs.
add_action('orillacart_extensions', static function (OrillaCart\Extension\Registry $registry) use ($classes): void {
    if (is_file(__DIR__ . '/vendor/scoper-autoload.php')) {
        require_once __DIR__ . '/vendor/scoper-autoload.php';
    } else {
        // Asked before the shop's autoloader, which knows these classes by another path and may load after this file.
        spl_autoload_register($classes, prepend: true);
    }
    OrillaCartExtensions\Platform\Services::on($registry)->get(OrillaCartExtensions\Platform\WordPress\OnTheShop::class)->register($registry);
});
