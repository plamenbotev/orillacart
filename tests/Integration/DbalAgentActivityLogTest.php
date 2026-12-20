<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Application\AgentActivityLog;
use OrillaCart\Agents\Infrastructure\Doctrine\DbalAgentActivityLog;
use OrillaCart\Tests\Fixtures\Agents\AgentActivityLogContract;

/** The counts of what agents did in MySQL, to the same contract as the tests' (CountingAgentActivityLogTest). */
final class DbalAgentActivityLogTest extends AgentActivityLogContract
{
    use ContractInMySql;

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function activity(): AgentActivityLog
    {
        return new DbalAgentActivityLog($this->entities());
    }

    private function clean(): void
    {
        $this->deleteOwn('agent_activity', 'platform LIKE %s', 'contract-1160-%');
    }
}
