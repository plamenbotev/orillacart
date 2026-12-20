<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Application\CallApprovals;
use OrillaCart\Assistant\Infrastructure\WordPress\OnceClaims;
use OrillaCart\Assistant\Infrastructure\WordPress\TransientCallApprovals;
use OrillaCart\Tests\Fixtures\Assistant\CallApprovalsContract;

/** The approvals as the site keeps them, to the same contract as the tests' (MemoryCallApprovalsTest). */
final class TransientCallApprovalsTest extends CallApprovalsContract
{
    protected function tearDown(): void
    {
        // Spent, their transients go; then the claims that spent them.
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach ($this->asked as $approval) {
            $this->approvals()->spend($approval);
            $wpdb->delete($wpdb->options, ['option_name' => '_orillacart_once_' . hash('sha256', 'mcp-approval|' . $approval->token)]);
        }
    }

    protected function approvals(): CallApprovals
    {
        return new TransientCallApprovals(new OnceClaims(ShopDatabase::keptClaims(), $this->clock), $this->clock);
    }
}
