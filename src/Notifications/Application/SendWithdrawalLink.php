<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailRegarding;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Returns\Application\WithdrawalLinks;
use OrillaCart\Returns\Application\WithdrawalRequests;

/**
 * Acknowledges a withdrawal from part of an order (FileDeclaredWithdrawal): what the consumer declared and when, and
 * the link that names the items, to the order's own address, in the order's language. A test order is never emailed; one the mail
 * system refused is tried again.
 */
final readonly class SendWithdrawalLink implements JobHandler, ShowsPayload
{
    use TriesAsMail;

    public function __construct(
        private OrderService $orders,
        private WithdrawalLinks $links,
        private EmailWriter $writer,
        private Mailer $mailer,
    ) {}

    public static function type(): string
    {
        return WithdrawalRequests::LINK_JOB;
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($jobs as $job) {
            $number = $job->payload['order'] ?? null;
            $token = $job->payload['token'] ?? null;
            if (!\is_int($number) || !\is_string($token)) {
                $progress->done($job, JobOutcome::fail('The job names no order or link.'));
                continue;
            }
            try {
                $order = $this->orders->order($number);
            } catch (OrderNotFound) {
                $progress->done($job, null);
                continue;
            }
            if ($order->test) {
                $progress->done($job, null);
                continue;
            }
            $declaredAt = explode('.', $token)[1] ?? '';
            $write = fn(): Email => $this->writer->write('withdrawal-link', $order->email, $order->locale, [
                'number' => $order->number,
                'link' => $this->links->url($token),
                'name' => $job->payload['name'] ?? '',
                'described' => $job->payload['part'] ?? null,
                'items' => [],
                'declared_at' => is_numeric($declaredAt) ? gmdate(\DATE_ATOM, (int) $declaredAt) : '',
                'confirmation_email' => $order->email,
            ], EmailRegarding::order($order->number));
            $progress->done($job, LetterOutcome::of($write, $this->mailer, 'The acknowledgement of the withdrawal was not sent: the mail system refused it.'));
        }

        return [];
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['order' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \is_int($payload['order'] ?? null) ? \sprintf('Order #%d: withdrawal acknowledgement email', $payload['order']) : 'Withdrawal acknowledgement email';
    }
}
