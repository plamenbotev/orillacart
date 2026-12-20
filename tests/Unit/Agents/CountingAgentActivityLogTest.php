<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentActivityLog;
use OrillaCart\Tests\Fixtures\Agents\AgentActivityLogContract;
use OrillaCart\Tests\Fixtures\Agents\CountingAgentActivityLog;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' counts of what agents did, to the same contract as MySQL's (DbalAgentActivityLogTest). */
final class CountingAgentActivityLogTest extends AgentActivityLogContract
{
    private ImmediateTransactions $transactions;
    private CountingAgentActivityLog $activity;

    protected function setUp(): void
    {
        $this->activity = new CountingAgentActivityLog();
        $this->activity->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function activity(): AgentActivityLog
    {
        return $this->activity;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
