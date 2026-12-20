<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Newsletter;

use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Newsletter\InMemorySubscribers;
use OrillaCart\Tests\Fixtures\Newsletter\SubscriberRepositoryContract;

/** The tests' newsletter sign-ups, to the same contract as MySQL's (DoctrineSubscriberRepositoryTest). */
final class InMemorySubscribersTest extends SubscriberRepositoryContract
{
    private ImmediateTransactions $transactions;
    private InMemorySubscribers $subscribers;

    protected function setUp(): void
    {
        $this->subscribers = new InMemorySubscribers();
        $this->subscribers->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function subscribers(): SubscriberRepository
    {
        return $this->subscribers;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
