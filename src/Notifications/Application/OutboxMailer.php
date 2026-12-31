<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Domain\QueuedMail;
use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\LoggedText;
use OrillaCart\Shared\Security\Signatures;
use Psr\Clock\ClockInterface;

/**
 * The shop's way to send an email (design 79, PLAN 1072). Sent while a transaction is open, the email is not sent:
 * it is queued as a job in the same transaction, so it is kept or dropped with the data it is about. A gift card's
 * codes mailed while its order was being saved reached the buyer even when the save rolled back, and opened
 * nothing. Sent outside a transaction, it goes at once, as before. The queue's table is in the shop's
 * database, so the email and the data are one commit; SendQueuedEmail sends it once the transaction is kept.
 *
 * Queued, the email counts as accepted: whether the mail system takes it is the job's to find out, and a refusal
 * is tried again there, then failed for the shop to see.
 *
 * The email is kept sealed in its own row, in the same transaction; the job holds only the row's id (PLAN 1148):
 * a job's payload is kept unsealed, and the jobs screens are open to staff who may only see the settings.
 */
final readonly class OutboxMailer implements Mailer
{
    public function __construct(
        private Mailer $mailer,
        private Transactions $transactions,
        private Jobs $jobs,
        private QueuedMails $mails,
        private ClockInterface $clock,
        private SubscriberRepository $subscribers,
        private ?Signatures $signatures = null,
    ) {}

    public function send(Email $email): bool
    {
        if (!$this->transactions->isOpen()) {
            return ($email->subscribers === null || $this->subscribers->isSubscribed($email->to))
                && $this->mailer->send($email);
        }
        $mail = $this->mails->keep(new QueuedMail(SendQueuedEmail::payload($email), $this->clock->now(), LoggedText::aboutMark($this->signatures, $email->to) ?? ''));
        $this->jobs->push(SendQueuedEmail::TYPE, SendQueuedEmail::job($mail, $email));

        return true;
    }
}
