<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Mailer;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/**
 * Keeps every email instead of sending it. Given the test's transactions, it keeps the shop's rule (design 79,
 * OutboxMailer): an email sent inside a transaction is queued with it, so it is kept once the transaction is and
 * never when it is rolled back, and the caller is told it was taken.
 */
final class SentMail implements Mailer
{
    /** @var list<Email> */
    public array $emails = [];
    /** Whether the mail system takes emails; one it refuses is not kept. */
    public bool $accepts = true;
    /** A recipient whose emails break the mail system with an error, as an add-on's filter might. */
    public ?string $breaksFor = null;
    /** A recipient the mail system refuses, as a bounced or blocked address. */
    public ?string $refusesFor = null;
    /** The test's transactions, when it keeps the rule above. */
    public ?ImmediateTransactions $transactions = null;

    public function send(Email $email): bool
    {
        if ($this->transactions?->isOpen() === true) {
            $this->transactions->whenKept(function () use ($email): void {
                try {
                    $this->deliver($email);
                } catch (\RuntimeException) {
                    // The queued mail's job fails and is tried again, not the work that sent it.
                }
            });

            return true;
        }

        return $this->deliver($email);
    }

    private function deliver(Email $email): bool
    {
        if ($this->breaksFor !== null && $email->to === $this->breaksFor) {
            throw new \RuntimeException('The mail system broke.');
        }
        if ($this->refusesFor !== null && $email->to === $this->refusesFor) {
            return false;
        }
        if ($this->accepts) {
            $this->emails[] = $email;
        }

        return $this->accepts;
    }

    /** @return list<string> "to: subject" of each email */
    public function summary(): array
    {
        return array_map(static fn(Email $email): string => "{$email->to}: {$email->subject}", $this->emails);
    }

    /** @return list<Email> the emails of a kind, as sent */
    public function ofKind(string $kind): array
    {
        return array_values(array_filter($this->emails, static fn(Email $email): bool => $email->kind === $kind));
    }
}
