<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailAttachment;
use OrillaCart\Notifications\Application\Dto\SubscriberMail;
use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Notifications\Domain\SentEmail;
use OrillaCart\Notifications\Domain\SentEmails;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;

/**
 * Sends an email that was sent while a transaction was open (OutboxMailer), once that transaction was kept: it
 * exists only if the data it is about does. It goes through the mail guard as any email does, so one to a test
 * order or a reserved address is still held. A mail the mail system refused is tried again after 1, 4, 16 and 64
 * minutes, then failed for the shop to look at. As with the order emails, a mail the mail system took is marked
 * sent, so a job run again never sends it twice.
 *
 * The email itself waits sealed in its own row (QueuedMail); the job names only that row, the kind of email and its
 * order (PLAN 1148): a job's payload is shown in the jobs screens and kept unsealed.
 */
final readonly class SendQueuedEmail implements JobHandler, ShowsPayload
{
    use TriesAsMail;

    public const string TYPE = 'mail.queued';

    /** A queued email whose job was given up is kept as long as the failed job, then forgotten. */
    public const string KEEP = 'P31D';

    public function __construct(
        private Mailer $mailer,
        private SentEmails $sent,
        private ClockInterface $clock,
        private Transactions $transactions,
        private QueuedMails $mails,
        private SubscriberRepository $subscribers,
        private Jobs $jobs,
    ) {}

    /**
     * The job of an email kept as the given row: its id, and what the overview says the email is.
     *
     * @return array{mail: int, kind: ?string, order: ?int}
     */
    public static function job(int $mail, Email $email): array
    {
        return ['mail' => $mail, 'kind' => $email->kind, 'order' => $email->orderNumber];
    }

    /**
     * The email as its row keeps it: its files' bytes in base64, as the column is JSON.
     *
     * @return array<string, mixed>
     */
    public static function payload(Email $email): array
    {
        return [
            'to' => $email->to,
            'subject' => $email->subject,
            'html' => $email->html,
            'text' => $email->text,
            'from_name' => $email->fromName,
            'from_address' => $email->fromAddress,
            'reply_to' => $email->replyTo,
            'kind' => $email->kind,
            'order' => $email->orderNumber,
            ...($email->subscribers === null ? [] : ['subscribers' => ['job' => $email->subscribers->job, 'arguments' => $email->subscribers->arguments]]),
            'attachments' => array_map(static fn(EmailAttachment $file): array => ['name' => $file->filename, 'content' => base64_encode($file->content)], $email->attachments),
        ];
    }

    /**
     * The email as it was kept (payload()); null when the array is not one.
     *
     * @param array<string, mixed> $payload
     */
    public static function email(array $payload): ?Email
    {
        $text = static fn(string $key): ?string => \is_string($payload[$key] ?? null) ? $payload[$key] : null;
        $to = $text('to');
        $subject = $text('subject');
        $html = $text('html');
        $plain = $text('text');
        $fromName = $text('from_name');
        $fromAddress = $text('from_address');
        if ($to === null || $subject === null || $html === null || $plain === null || $fromName === null || $fromAddress === null) {
            return null;
        }
        $files = [];
        foreach (\is_array($payload['attachments'] ?? null) ? $payload['attachments'] : [] as $file) {
            $content = \is_array($file) && \is_string($file['content'] ?? null) ? base64_decode($file['content'], true) : false;
            if (!\is_array($file) || !\is_string($file['name'] ?? null) || $content === false) {
                return null;
            }
            $files[] = new EmailAttachment($file['name'], $content);
        }
        $subscribers = null;
        if (\array_key_exists('subscribers', $payload)) {
            $only = $payload['subscribers'];
            if (!\is_array($only) || !\array_key_exists('job', $only)) {
                return null;
            }
            try {
                $subscribers = SubscriberMail::from($only['job'], $only['arguments'] ?? null);
            } catch (\InvalidArgumentException) {
                return null;
            }
        }
        $order = $payload['order'] ?? null;

        return new Email($to, $subject, $html, $plain, $fromName, $fromAddress, $text('reply_to'), $text('kind'), \is_int($order) ? $order : null, $files, $subscribers);
    }

    public static function type(): string
    {
        return self::TYPE;
    }

    public function lockSeconds(): int
    {
        return 300;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($progress->oneByOne($jobs) as $job) {
            $progress->done($job, $this->send($job));
        }

        return [];
    }

    private function send(QueuedJob $job): ?JobOutcome
    {
        $row = \is_int($job->payload['mail'] ?? null) ? $job->payload['mail'] : null;
        if ($row === null) {
            return JobOutcome::fail('The job names no email.');
        }
        $email = self::email($this->mails->find($row)?->email() ?? []);
        if ($email === null) {
            return JobOutcome::fail('The email is no longer kept: its recipient was erased, or it waited longer than a month.');
        }
        $mark = "queued:{$job->id}:{$job->version}";
        if ($this->sent->wasSent($mark)) {
            return null;
        }
        // A refusal by the transport leaves the condition in place for the next attempt.
        $only = $email->subscribers;
        if ($only !== null && !$this->subscribers->isSubscribed($email->to)) {
            $this->transactions->run(function () use ($row, $only): void {
                $this->mails->forget($row);
                if ($only->job !== null) {
                    $this->jobs->push($only->job, $only->arguments);
                }
            });

            return null;
        }
        if (!$this->mailer->send($email)) {
            return JobOutcome::retry('The mail system refused the email.');
        }
        try {
            $this->transactions->run(function () use ($mark, $row): void {
                $this->sent->remember(new SentEmail($mark, $this->clock->now()));
                $this->mails->forget($row);
            });
        } catch (\Throwable) {
            return JobOutcome::fail('The email went to the mail system, but marking it sent failed, so it is not sent again: it may have arrived.');
        }

        return null;
    }

    /**
     * The emails kept for jobs given up a month ago.
     *
     * @return int how many were forgotten
     */
    public function forgetLeft(): int
    {
        return $this->transactions->run(fn(): int => $this->mails->forgetBefore($this->clock->now()->sub(new \DateInterval(self::KEEP))));
    }

    /**
     * The emails waiting for a person erased: they are not written to afterwards.
     */
    public function forgetAbout(string $mark): void
    {
        if ($mark !== '') {
            $this->transactions->run(fn(): int => $this->mails->forgetAbout($mark));
        }
    }

    /**
     * Only the row's id, the kind and the order.
     */
    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['mail' => true, 'kind' => true, 'order' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        $kind = \is_string($payload['kind'] ?? null) ? str_replace('_', ' ', $payload['kind']) : 'shop';
        $order = $payload['order'] ?? null;

        return \is_int($order) ? \sprintf('Order #%d: %s email', $order, $kind) : \sprintf('%s email', ucfirst($kind));
    }
}
