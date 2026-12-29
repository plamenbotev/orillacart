<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\NamesPeople;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Returns\Application\WithdrawalRequests;

/**
 * Tells of a declared withdrawal that no open order was found for: the consumer, so they can put right what they
 * mistyped, and the shop, so it can look for the order. Anyone can type any address, so the consumer's email repeats
 * neither the name nor the words typed.
 */
final readonly class SendUnmatchedWithdrawal implements JobHandler, NamesPeople, ShowsPayload
{
    use TriesAsMail;

    public function __construct(
        private EmailWriter $writer,
        private Mailer $mailer,
    ) {}

    public static function type(): string
    {
        return WithdrawalRequests::UNMATCHED_JOB;
    }

    public static function emailsIn(array $payload): array
    {
        return [$payload['email'] ?? null];
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($jobs as $job) {
            $number = $job->payload['order'] ?? null;
            $email = $job->payload['email'] ?? null;
            $declaredAt = $job->payload['declared_at'] ?? null;
            if (!\is_int($number) || !\is_string($email) || !\is_int($declaredAt)) {
                $progress->done($job, JobOutcome::fail('The job does not hold a declaration.'));
                continue;
            }
            $at = gmdate(\DATE_ATOM, $declaredAt);
            // The language they declared in: there is no order to take it from.
            $locale = \is_string($job->payload['locale'] ?? null) ? $job->payload['locale'] : null;
            $write = ($job->payload['to_shop'] ?? null) === true
                ? fn(): Email => $this->writer->write('withdrawal-unmatched', $this->writer->shopAddress(), null, [
                    'number' => $number,
                    'name' => $job->payload['name'] ?? '',
                    'described' => $job->payload['part'] ?? null,
                    'items' => [],
                    'declared_at' => $at,
                    'confirmation_email' => $email,
                ], EmailRegarding::replyTo($email))
                : fn(): Email => $this->writer->write('withdrawal-not-found', $email, $locale, ['number' => $number, 'asked_at' => $at]);
            $progress->done($job, LetterOutcome::of($write, $this->mailer, 'The email about a withdrawal without an order was not sent: the mail system refused it.'));
        }

        return [];
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['order' => true, 'declared_at' => true, 'to_shop' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Withdrawal from order #%s, which was not found: email', \is_int($payload['order'] ?? null) ? $payload['order'] : '?');
    }
}
