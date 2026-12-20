<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\CallApprovals;
use OrillaCart\Tests\Fixtures\Assistant\CallApprovalsContract;
use OrillaCart\Tests\Fixtures\Assistant\MemoryCallApprovals;

/** The tests' approvals, to the same contract as the site's (TransientCallApprovalsTest). */
final class MemoryCallApprovalsTest extends CallApprovalsContract
{
    private ?MemoryCallApprovals $approvals = null;

    protected function approvals(): CallApprovals
    {
        return $this->approvals ??= new MemoryCallApprovals($this->clock);
    }
}
