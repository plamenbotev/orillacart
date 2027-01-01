<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\ShowsPayload;

/**
 * Gives back money that came for an order which closed unpaid and could not open again (see
 * Refunds::giveBackUnclaimed()). A job, so the provider is asked outside the transaction that settled the
 * payment, with nothing locked. A refund the provider did not answer waits on the order screen to be tried again.
 * Each job is reported as its provider answered.
 */
final readonly class GiveBackLatePayments implements JobHandler, ShowsPayload
{
    public const string TYPE = 'payment.give_back';

    public function __construct(private Refunds $refunds) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return 'payments';
    }

    public function maxAttempts(): int
    {
        return 1;
    }

    public function retryAfter(int $attempt): int
    {
        return 60;
    }

    /** One refund asked of the provider. */
    public function lockSeconds(): int
    {
        return 300;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        // Each payment is settled as its refund is asked for, so a worker killed mid-batch asks for one again, not all.
        foreach ($progress->oneByOne($jobs) as $job) {
            $payment = $job->payload['payment'] ?? null;
            if (!\is_int($payment)) {
                $progress->done($job, JobOutcome::fail('The job does not name a payment.'));
                continue;
            }
            $reason = $job->payload['reason'] ?? null;
            $this->refunds->giveBackUnclaimed($payment, \is_string($reason) && $reason !== '' ? mb_substr($reason, 0, 200) : null);
            $progress->done($job);
        }

        return [];
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['payment' => true, 'reason' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Payment #%s: give back money that came after its order closed', \is_int($payload['payment'] ?? null) ? $payload['payment'] : '?');
    }
}
