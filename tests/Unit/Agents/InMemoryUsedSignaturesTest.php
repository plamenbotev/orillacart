<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\InMemoryUsedSignatures;
use OrillaCart\Tests\Fixtures\Agents\UsedSignaturesContract;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use Symfony\Component\Clock\MockClock;

final class InMemoryUsedSignaturesTest extends UsedSignaturesContract
{
    private ImmediateTransactions $transactions;

    protected function signatures(): UsedSignatures
    {
        $signatures = new InMemoryUsedSignatures($this->clock = new MockClock('2026-12-15 10:00:00'));
        $signatures->transactions = $this->transactions = new ImmediateTransactions();

        return $signatures;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
