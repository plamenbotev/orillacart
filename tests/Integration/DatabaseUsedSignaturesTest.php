<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Agents\Infrastructure\WordPress\DatabaseUsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\UsedSignaturesContract;
use Symfony\Component\Clock\MockClock;

/** The taken signatures as the site keeps them, to the same contract as the tests' fake. */
final class DatabaseUsedSignaturesTest extends UsedSignaturesContract
{
    protected function signatures(): UsedSignatures
    {
        return new DatabaseUsedSignatures($this->clock = new MockClock('2026-12-15 10:00:00'), ShopDatabase::keptClaims());
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return ShopDatabase::transactions()->run(static fn(): mixed => $work());
    }

    protected function tearDown(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        // Only this test's: they end on its clock's day, long before any real request's.
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d', $wpdb->options, $wpdb->esc_like('_orillacart_ucp_sig_') . '%', new MockClock('2026-12-16 00:00:00')->now()->getTimestamp()));
        parent::tearDown();
    }
}
