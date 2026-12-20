<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;

/**
 * For a fake that sends something out of the shop (a mail): given the test's transactions, what it sends inside one
 * is recorded once that transaction is kept and never when it rolls back, as the shop's mail outbox does (design 79).
 * Given the shop's email settings, it sends no email of a kind the shop switched off, as the site's senders do
 * (PLAN 1201).
 */
trait SentWithTransactions
{
    public ?ImmediateTransactions $transactions = null;

    public ?EmailSettingsRepository $emailSettings = null;

    /** Whether the shop sends emails of the kind: always, without settings given. */
    private function sends(EmailKind $kind): bool
    {
        return $this->emailSettings?->load()->sends($kind) ?? true;
    }

    /** @param \Closure(): void $record */
    private function whenSent(\Closure $record): void
    {
        if ($this->transactions === null) {
            $record();

            return;
        }
        $this->transactions->whenKept($record);
    }
}
