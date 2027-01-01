<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Application;

use OrillaCart\Extension\Marketing\ForgetsSubscribers;
use OrillaCart\Extension\Marketing\Subscriber as ListSubscriber;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\KeptAtErasure;
use OrillaCart\Jobs\Application\ShowsPayload;
use Psr\Log\LoggerInterface;

/**
 * Tells a mailing list how an email stands at the shop now: subscribed, or not (unsubscribed, or erased). A list and
 * an email have one job (keyOf()), so what the list hears last is how it stands: an erasure that comes late does not
 * take off someone who signed up again. A list that cannot be reached is asked again later; one the shop no longer
 * sends to is left alone, except to erase.
 */
final readonly class SyncSubscriber implements JobHandler, KeptAtErasure, ShowsPayload
{
    public const string TYPE = 'newsletter.sync';

    public function __construct(
        private Newsletter $newsletter,
        private LoggerInterface $logger,
    ) {}

    public static function keyOf(string $list, string $email): string
    {
        return "{$list}:{$email}";
    }

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function queue(): string
    {
        return 'mail';
    }

    public static function emailsIn(array $payload): array
    {
        return [$payload['email'] ?? null];
    }

    public function maxAttempts(): int
    {
        return 6;
    }

    public function retryAfter(int $attempt): int
    {
        return 60 * 4 ** ($attempt - 1);
    }

    /** One call to the list. */
    public function lockSeconds(): int
    {
        return 60;
    }

    public function handle(QueuedJob $job): JobOutcome
    {
        $email = $job->payload['email'] ?? null;
        $forget = ($job->payload['forget'] ?? false) === true;
        $list = \is_string($job->payload['list'] ?? null) ? $this->newsletter->list($job->payload['list'], left: $forget) : null;
        if (!\is_string($email) || $list === null) {
            return JobOutcome::done();
        }
        // To a list the shop left, only an erasure goes, whoever signed up since: the list has them from before.
        $subscriber = $forget && $this->newsletter->list($list->id()) === null ? null : $this->newsletter->standing($email);
        try {
            if ($subscriber === null && $forget && $list instanceof ForgetsSubscribers) {
                $list->forget($email);
            } elseif ($subscriber === null) {
                $list->unsubscribe($email);
            } else {
                $list->subscribe(new ListSubscriber($subscriber->email(), $subscriber->firstName(), $subscriber->lastName(), $subscriber->consent(), $subscriber->subscribedAt(), $subscriber->source()->value));
            }
        } catch (ProviderUnavailable $e) {
            return JobOutcome::retry($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->error('The mailing list {list} failed: {message}', ['list' => $list->id(), 'message' => $e->getMessage(), 'exception' => $e]);

            return JobOutcome::fail(\sprintf('The mailing list %s failed: %s', $list->id(), $e->getMessage()));
        }

        return JobOutcome::done();
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['list' => true, 'forget' => true]);
    }

    public function shownKey(string $uniqueKey): ?string
    {
        // Its key names the subscriber's email.
        return null;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        // Shown to staff who may only see the settings: the list, not who signed up (PLAN 1163).
        return \sprintf('Tell the mailing list %s about a subscriber', \is_string($payload['list'] ?? null) ? $payload['list'] : '?');
    }
}
