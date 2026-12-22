<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\RolledBackCaches;

/**
 * WordPress's object cache around an extension's test (design 69): while it runs, nothing new is added (what a query reads
 * is not kept). What a test's changes left in it the shop lets go, as after any transaction it rolls back.
 */
final readonly class WordPressRolledBackCaches implements RolledBackCaches
{
    public function around(\Closure $work): mixed
    {
        $suspended = wp_suspend_cache_addition();
        wp_suspend_cache_addition(true);
        try {
            return $work();
        } finally {
            wp_suspend_cache_addition($suspended);
        }
    }
}
