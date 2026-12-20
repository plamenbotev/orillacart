<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Agents\Infrastructure\Doctrine\DoctrineAgentCheckoutRepository;
use OrillaCart\Tests\Fixtures\Agents\AgentCheckoutRepositoryContract;

/** The agents' checkout sessions in MySQL, to the same contract as the tests' (InMemoryAgentCheckoutsTest). */
final class DoctrineAgentCheckoutRepositoryTest extends AgentCheckoutRepositoryContract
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

    protected function checkouts(): AgentCheckoutRepository
    {
        return new DoctrineAgentCheckoutRepository($this->entities(), $this->loaded());
    }

    private function clean(): void
    {
        $this->deleteOwn('agent_checkouts', 'agent = %s', self::AGENT);
    }
}
