<?php

/**
 * Plugin Name:       OrillaCart Extensions
 * Description:       Extensions for OrillaCart, written in its script language: shipping methods, slots, columns, jobs, screens and more, made in the shop's admin.
 * Version:           2.0.0-dev
 * Requires at least: 6.7
 * Requires PHP:      8.5
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       orillacart
 */

declare(strict_types=1);

// A companion of OrillaCart (design 81): OrillaCart loads its code as it boots, by orillacart-companion.php; alone
// it does nothing.
defined('ABSPATH') || exit;
