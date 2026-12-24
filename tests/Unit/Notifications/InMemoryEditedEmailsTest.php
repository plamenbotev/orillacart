<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\EditedEmailsContract;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryEditedEmails;

/** The tests' keeper of the emails the shop wrote, to the same contract as MySQL's (DoctrineEditedEmailsTest). */
final class InMemoryEditedEmailsTest extends EditedEmailsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryEditedEmails $store;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->store = new InMemoryEditedEmails();
        $this->store->transactions = $this->transactions;
    }

    protected function emails(): EditedEmails
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function forget(): void {}
}
