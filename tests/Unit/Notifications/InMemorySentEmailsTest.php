<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\SentEmails;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\InMemorySentEmails;
use OrillaCart\Tests\Fixtures\Notifications\SentEmailsContract;

/** The tests' emails sent, to the same contract as MySQL's (DoctrineSentEmailsTest). */
final class InMemorySentEmailsTest extends SentEmailsContract
{
    private ImmediateTransactions $transactions;
    private InMemorySentEmails $store;

    protected function setUp(): void
    {
        $this->store = new InMemorySentEmails();
        $this->store->transactions = $this->transactions = new ImmediateTransactions();
    }

    protected function sentEmails(): SentEmails
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
