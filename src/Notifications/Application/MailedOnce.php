<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Domain\SentEmail;
use OrillaCart\Notifications\Domain\SentEmails;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Sends a mail job's email once, and says what the job came to: the one owner of both for every job that is one email.
 * A mail the mail system took is marked sent before the job ends, so the job run again (its worker stopped, or its end
 * was not saved) sends nothing. One that went but could not be marked is failed for the shop to look at, not tried
 * again, as it may have arrived (review OC-001); only a worker stopped between the two is left to send twice. What
 * one that did not go comes to is MailOutcome's.
 */
final readonly class MailedOnce
{
    /** How long sent jobs are remembered: longer than any job waits or is retried. */
    private const string REMEMBER_FOR = 'P30D';

    public function __construct(
        private SentEmails $sent,
        private Mailer $mailer,
        private ClockInterface $clock,
        private Transactions $transactions,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param \Closure(): ?JobOutcome $send  sends it: null once the mail system took it, or what the job came to
     *                                       without a mail
     * @param (\Closure(): void)|null $along what is saved with the mark
     */
    public function send(QueuedJob $job, \Closure $send, ?\Closure $along = null): JobOutcome
    {
        // A job pushed again is new news, and sends again.
        $mark = $job->pushed();
        if ($this->sent->wasSent($mark)) {
            return JobOutcome::done();
        }
        $instead = MailOutcome::of($send);
        if ($instead !== null) {
            return $instead;
        }
        try {
            // Its own transaction, after the mail went: none is held open while the mail server answers.
            $this->transactions->run(function () use ($mark, $along): void {
                $this->sent->remember(new SentEmail($mark, $this->clock->now()));
                if ($along !== null) {
                    $along();
                }
            });
        } catch (\Throwable $e) {
            $this->logger->error('The email of job {type} {job} went out, but marking it sent failed: {message}', ['type' => $job->type, 'job' => $job->id, 'message' => $e->getMessage(), 'exception' => $e]);

            return JobOutcome::fail('The email went to the mail system, but marking it sent failed, so it is not sent again: it may have arrived. Check with whom it was for before sending it by hand.');
        }

        return JobOutcome::done();
    }

    /**
     * A letter the job writes itself.
     *
     * @param \Closure(): Email $write   writes it (EmailWriter::write())
     * @param string            $refused what the job says when the mail system refused it
     */
    public function letter(QueuedJob $job, \Closure $write, string $refused): JobOutcome
    {
        return $this->send($job, fn(): ?JobOutcome => $this->mailer->send($write()) ? null : JobOutcome::retry($refused));
    }

    /**
     * @return int how many sent jobs were forgotten
     */
    public function forgetSent(): int
    {
        return $this->transactions->run(fn(): int => $this->sent->forgetBefore($this->clock->now()->sub(new \DateInterval(self::REMEMBER_FOR))));
    }
}
