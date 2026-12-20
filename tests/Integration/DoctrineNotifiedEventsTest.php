<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Payment\Infrastructure\Doctrine\DoctrineNotifiedEvents;
use OrillaCart\Tests\Fixtures\Payment\NotifiedEventsContract;

/** The providers' handled events in MySQL, to the same contract as the tests' (InMemoryNotifiedEventsTest). */
final class DoctrineNotifiedEventsTest extends NotifiedEventsContract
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

    protected function events(): NotifiedEvents
    {
        return new DoctrineNotifiedEvents($this->entities(), $this->loaded());
    }

    protected function asAnotherRequest(): void
    {
        $this->entities()->clear();
    }

    private function clean(): void
    {
        $this->deleteOwn('payment_events', 'gateway IN (%s, %s)', 'contract-1160', 'contract-11600');
    }
}
