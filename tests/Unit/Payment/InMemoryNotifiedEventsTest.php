<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Payment;

use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Payment\InMemoryNotifiedEvents;
use OrillaCart\Tests\Fixtures\Payment\NotifiedEventsContract;

/** The tests' handled events, to the same contract as MySQL's (DoctrineNotifiedEventsTest). */
final class InMemoryNotifiedEventsTest extends NotifiedEventsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryNotifiedEvents $events;

    protected function setUp(): void
    {
        $this->events = new InMemoryNotifiedEvents();
        $this->events->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function events(): NotifiedEvents
    {
        return $this->events;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
