<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Ordering\Domain\OrderNotFound;

/**
 * Sends the order emails queued by OrderEmails, each once (MailedOnce). A mail the mail system refused is tried again
 * after 1, 4, 16 and 64 minutes, then failed for the shop to look at; one whose template fails is failed at once.
 */
final readonly class SendOrderEmails implements JobHandler, ShowsPayload
{
    use TriesAsMail;

    public const string TYPE = 'mail.order';

    public function __construct(
        private OrderEmails $emails,
        private MailedOnce $once,
    ) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    /** One mail, a while with a slow mail server. */
    public function lockSeconds(): int
    {
        return 300;
    }

    public function handle(QueuedJob $job): JobOutcome
    {
        $kind = EmailKind::tryFrom(\is_string($job->payload['kind'] ?? null) ? $job->payload['kind'] : '');
        $order = $job->payload['order'] ?? null;
        if ($kind === null || !\is_int($order)) {
            return JobOutcome::fail('The job does not name an order and a kind of email.');
        }

        return $this->once->send($job, function () use ($job, $order, $kind): ?JobOutcome {
            try {
                $this->emails->send($order, $kind, \is_int($job->payload['note'] ?? null) ? $job->payload['note'] : null, self::refund($job->payload['refund'] ?? null));
            } catch (OrderNotFound) {
                // Deleted since: nobody to write to about it.
                return JobOutcome::done();
            }

            return null;
        });
    }

    /** The order, the kind of email and the note's id; a refund's details stay out. */
    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['order' => true, 'kind' => true, 'note' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        $kind = EmailKind::tryFrom(\is_string($payload['kind'] ?? null) ? $payload['kind'] : '');

        return \sprintf('Order #%s: %s email', \is_int($payload['order'] ?? null) ? $payload['order'] : '?', $kind === null ? 'unknown' : str_replace('_', ' ', $kind->value));
    }

    /**
     * @return array{amount: string, full: bool, quantities: list<array{line: int, quantity: int}>, credit?: string|null, credit_note?: string|null}|null
     */
    private static function refund(mixed $refund): ?array
    {
        if (!\is_array($refund) || !\is_string($refund['amount'] ?? null)) {
            return null;
        }
        $quantities = [];
        foreach (\is_array($refund['quantities'] ?? null) ? $refund['quantities'] : [] as $line) {
            if (\is_array($line) && \is_int($line['line'] ?? null) && \is_int($line['quantity'] ?? null)) {
                $quantities[] = ['line' => $line['line'], 'quantity' => $line['quantity']];
            }
        }

        return ['amount' => $refund['amount'], 'full' => ($refund['full'] ?? false) === true, 'quantities' => $quantities, 'credit' => \in_array($refund['credit'] ?? null, ['store_credit', 'gift_card'], true) ? $refund['credit'] : null, 'credit_note' => \is_string($refund['credit_note'] ?? null) ? $refund['credit_note'] : null];
    }
}
