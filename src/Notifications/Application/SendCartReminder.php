<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;

/**
 * Reminds a customer of the cart they left at checkout, in the mail lane. A mail the mail system refused is tried
 * again after a while; one sent is not sent again.
 */
final readonly class SendCartReminder implements JobHandler, ShowsPayload
{
    use TriesAsMail;

    public const string TYPE = 'mail.cart_reminder';

    public function __construct(private CartReminders $reminders) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public function handle(QueuedJob $job): ?JobOutcome
    {
        $id = $job->payload['abandoned'] ?? null;
        if (!\is_int($id)) {
            return JobOutcome::fail('The job names no abandoned cart.');
        }

        return MailOutcome::of(function () use ($id): null {
            $this->reminders->send($id);

            return null;
        });
    }

    /** The abandoned cart's id. */
    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['abandoned' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Cart reminder for abandoned cart %s', \is_int($payload['abandoned'] ?? null) ? $payload['abandoned'] : '?');
    }
}
