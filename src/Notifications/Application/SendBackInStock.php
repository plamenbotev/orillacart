<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;
use Psr\Clock\ClockInterface;

/**
 * Writes to those waiting for an item that is back in stock, in the mail lane, a batch at a time. A mail the
 * mail system refused is tried again after a while; the ones already sent are forgotten, and not sent twice.
 */
final readonly class SendBackInStock implements JobHandler, ShowsPayload
{
    use TriesAsMail;

    public const string TYPE = 'mail.back_in_stock';

    public function __construct(
        private BackInStock $backInStock,
        private ClockInterface $clock,
    ) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public function lockSeconds(): int
    {
        return 600;
    }

    public function handle(QueuedJob $job): ?JobOutcome
    {
        $item = $job->payload['item'] ?? null;
        if (!\is_string($item)) {
            return JobOutcome::fail('The job names no item.');
        }

        return MailOutcome::of(fn(): JobOutcome => $this->backInStock->send($item) ? JobOutcome::reschedule($this->clock->now()) : JobOutcome::done());
    }

    /** The stock item's key. */
    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['item' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Back in stock emails for %s', \is_string($payload['item'] ?? null) ? $payload['item'] : '?');
    }
}
