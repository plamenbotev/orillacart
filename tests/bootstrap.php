<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// Integration tests run inside wp-env and load the WordPress install there; unit tests never load WordPress.
$wpLoad = getenv('ORILLACART_WP_LOAD');
if (is_string($wpLoad) && $wpLoad !== '') {
    // An add-on, as another plugin registers it: hooked before WordPress loads (as WordPress's own test suite
    // hooks its filters), since the shop reads the registry by wp_loaded to register the add-ons' product blocks.
    $GLOBALS['wp_filter'] = [
        'orillacart_extensions' => [10 => [['function' => OrillaCart\Tests\Fixtures\Extension\TestAddOn::register(...), 'accepted_args' => 1]]],
        // The shop is not in UTC, as most are not (design 79, PLAN 1069): a date read or compared in the server's
        // zone instead of the shop's is then off by hours, and a test shows it. Sofia is two or three hours ahead,
        // and changes its clock in the year.
        'pre_option_timezone_string' => [10 => [['function' => static fn(): string => 'Europe/Sofia', 'accepted_args' => 1]]],
    ];
    if (getenv('ORILLACART_STARTER') === '1') {
        // The starter plugin (PLAN 1304) in a run of its own, active beside the shop: WordPress loads it, as any plugin.
        $GLOBALS['wp_filter']['option_active_plugins'] = [10 => [['function' => static fn(mixed $active): array => [...(is_array($active) ? $active : []), 'orillacart/examples/orillacart-bookings/orillacart-bookings.php'], 'accepted_args' => 1]]];
    }
    // A shop request runs WordPress's front controller; keys are honoured there only.
    $_SERVER['SCRIPT_FILENAME'] = dirname($wpLoad) . '/index.php';
    require $wpLoad;
} else {
    // The companions the repository carries, loaded as a site loads them (design 81), from their own folders and
    // by their own loader, never by Composer's: in the test site WordPress loads them from where it mounts them,
    // and a class loaded from two paths is declared twice.
    OrillaCart\Platform\Companion\Companions::inSource(dirname(__DIR__));
}

// Every test holds the code to its contracts, whatever the site's WP_DEBUG (design 79).
OrillaCart\Shared\Domain\Contract::configure(true);
