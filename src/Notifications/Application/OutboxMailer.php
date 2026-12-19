<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The shop's way to send an email (design 79, PLAN 1072). Sent while a transaction is open, the email is not sent:
 * it is queued as a job in the same transaction, so it is kept or dropped with the data it is about. A gift card's
 * codes mailed while its order was being saved reached the buyer even when the save rolled back, and opened
 * nothing (F38). Sent outside a transaction, it goes at once, as before. The queue's table is in the shop's
 * database, so the email and the data are one commit; SendQueuedEmail sends it once the transaction is kept.
 *
 * Queued, the email counts as accepted: whether the mail system takes it is the job's to find out, and a refusal
 * is tried again there, then failed for the shop to see.
 */
final readonly class OutboxMailer implements Mailer
{
    public function __construct(
        private Mailer $mailer,
        private Transactions $transactions,
        private Jobs $jobs,
    ) {}

    public function send(Email $email): bool
    {
        if (!$this->transactions->isOpen()) {
            return $this->mailer->send($email);
        }
        $this->jobs->push(SendQueuedEmail::TYPE, SendQueuedEmail::payload($email));

        return true;
    }
}
