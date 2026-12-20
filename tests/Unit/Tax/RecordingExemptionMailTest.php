<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Tax;

use OrillaCart\Tax\Application\ExemptionMail;
use OrillaCart\Tests\Fixtures\Notifications\MailInTestTransactions;
use OrillaCart\Tests\Fixtures\Tax\ExemptionMailContract;
use OrillaCart\Tests\Fixtures\Tax\RecordingExemptionMail;

/** The tests' emails about exemption certificates, to the same contract as the site's (ExemptionEmailsMailTest). */
final class RecordingExemptionMailTest extends ExemptionMailContract
{
    use MailInTestTransactions;

    private RecordingExemptionMail $fake;

    protected function setUp(): void
    {
        $this->fake = new RecordingExemptionMail();
        $this->fake->transactions = $this->mailTransactions();
        $this->fake->emailSettings = $this->mailSettings();
    }

    protected function mail(): ExemptionMail
    {
        return $this->fake;
    }

    protected function shopAddress(): string
    {
        return 'shop';
    }

    protected function reached(): array
    {
        return array_column($this->fake->sent, 'to');
    }
}
