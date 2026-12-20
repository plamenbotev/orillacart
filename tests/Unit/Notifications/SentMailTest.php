<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Mailer;
use OrillaCart\Tests\Fixtures\Notifications\MailerContract;
use OrillaCart\Tests\Fixtures\Notifications\MailInTestTransactions;
use OrillaCart\Tests\Fixtures\Notifications\SentMail;

/** The tests' mail, given their transactions, to the same contract as the site's (OutboxMailerTest). */
final class SentMailTest extends MailerContract
{
    use MailInTestTransactions;

    private SentMail $mail;

    protected function setUp(): void
    {
        $this->mail = new SentMail();
        $this->mail->transactions = $this->mailTransactions();
    }

    protected function mailer(): Mailer
    {
        return $this->mail;
    }

    protected function reached(): array
    {
        return array_map(static fn(Email $email): string => $email->to, $this->mail->emails);
    }
}
