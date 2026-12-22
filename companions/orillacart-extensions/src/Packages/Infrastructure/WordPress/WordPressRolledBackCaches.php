<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\RolledBackCaches;
use OrillaCart\Shared\WordPress\RolledBackObjectCache;

/**
 * WordPress's object cache around an extension's test (design 69). While it runs, nothing new is added (what a
 * query reads is not kept); afterwards the groups a test can write to are let go, as after any rolled-back
 * transaction of the shop's (RolledBackObjectCache). Tests are run by hand, rarely: the cost is the next requests
 * reading from the database again.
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
            RolledBackObjectCache::letGo();
        }
    }
}
