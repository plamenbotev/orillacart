<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Tests\Fixtures\Agents\AgentCheckoutRepositoryContract;
use OrillaCart\Tests\Fixtures\Agents\InMemoryAgentCheckouts;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The tests' agents' checkout sessions, to the same contract as MySQL's (DoctrineAgentCheckoutRepositoryTest). */
final class InMemoryAgentCheckoutsTest extends AgentCheckoutRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemoryAgentCheckouts $checkouts;

    protected function setUp(): void
    {
        $this->checkouts = new InMemoryAgentCheckouts($this->transactions = new ImmediateTransactions());
    }

    protected function checkouts(): AgentCheckoutRepository
    {
        return $this->checkouts;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
