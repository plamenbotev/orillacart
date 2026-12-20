<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\GiftCards;

use OrillaCart\GiftCards\Application\GiftCardMail;
use OrillaCart\Tests\Fixtures\GiftCards\GiftCardMailContract;
use OrillaCart\Tests\Fixtures\GiftCards\SentGiftCards;
use OrillaCart\Tests\Fixtures\Notifications\MailInTestTransactions;

/** The tests' gift card email, to the same contract as the site's (GiftCardEmailsMailTest). */
final class SentGiftCardsTest extends GiftCardMailContract
{
    use MailInTestTransactions;

    private SentGiftCards $fake;

    protected function setUp(): void
    {
        $this->fake = new SentGiftCards();
        $this->fake->transactions = $this->mailTransactions();
        $this->fake->emailSettings = $this->mailSettings();
    }

    protected function mail(): GiftCardMail
    {
        return $this->fake;
    }

    protected function reached(): array
    {
        return array_column($this->fake->sent, 'to');
    }
}
