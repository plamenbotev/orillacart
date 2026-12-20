<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryQueuedMails;
use OrillaCart\Tests\Fixtures\Notifications\QueuedMailsContract;

/** The tests' emails waiting to be sent, to the same contract as MySQL's (DoctrineQueuedMailsTest). */
final class InMemoryQueuedMailsTest extends QueuedMailsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryQueuedMails $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryQueuedMails();
        $this->store->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function queuedMails(): QueuedMails
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
