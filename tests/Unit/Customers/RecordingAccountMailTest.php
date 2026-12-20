<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Customers\Application\AccountMail;
use OrillaCart\Tests\Fixtures\Customers\AccountMailContract;
use OrillaCart\Tests\Fixtures\Customers\RecordingAccountMail;
use OrillaCart\Tests\Fixtures\Notifications\MailInTestTransactions;

/** The tests' emails of signing up, to the same contract as the site's (AccountEmailsMailTest). */
final class RecordingAccountMailTest extends AccountMailContract
{
    use MailInTestTransactions;

    private RecordingAccountMail $fake;

    protected function setUp(): void
    {
        $this->fake = new RecordingAccountMail();
        $this->fake->transactions = $this->mailTransactions();
        $this->fake->emailSettings = $this->mailSettings();
    }

    protected function mail(): AccountMail
    {
        return $this->fake;
    }

    protected function reached(): array
    {
        return array_column($this->fake->sent, 'to');
    }
}
