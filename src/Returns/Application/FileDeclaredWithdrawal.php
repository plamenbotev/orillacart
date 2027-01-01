<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobProgress;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Jobs\Application\NamesPeople;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Jobs\Application\TriesAsMail;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Returns\Application\Dto\DeclareWithdrawal;
use OrillaCart\Returns\Application\Dto\FindWithdrawableOrder;
use OrillaCart\Returns\Domain\ReturnRuleViolation;
use OrillaCart\Returns\Domain\WithdrawalOrderNotFound;
use Psr\Log\LoggerInterface;

/**
 * Finds the order a declaration is of (WithdrawalRequests::declare()) and files it. In a job, so neither the page's
 * answer nor how long it took says whether the order exists.
 *
 * - The whole order: a return of all that is left, as Returns::withdraw() files it.
 * - A part, in the consumer's words: the order needs the shop's attention with those words, and the acknowledgement
 *   brings a link to name the items exactly. The withdrawal counts from when it was declared either way.
 * - Either is marked for the shop as not confirmed by email until the customer says it is theirs, from the link in the
 *   acknowledgement: the number and the email are no proof of who sent it.
 * - No such order, or nothing left of it: the consumer is told so, and the shop is told of the declaration.
 */
final readonly class FileDeclaredWithdrawal implements JobHandler, NamesPeople, ShowsPayload
{
    use TriesAsMail;

    public const string TYPE = 'returns.withdrawal';

    public function __construct(
        private Returns $returns,
        private OrderService $orders,
        private WithdrawalRequests $requests,
        private Jobs $jobs,
        private LoggerInterface $logger,
    ) {}

    public static function type(): string
    {
        return self::TYPE;
    }

    public static function emailsIn(array $payload): array
    {
        return [$payload['email'] ?? null];
    }

    public function handle(array $jobs, JobProgress $progress): array
    {
        foreach ($progress->oneByOne($jobs) as $job) {
            $number = $job->payload['order'] ?? null;
            $email = $job->payload['email'] ?? null;
            $name = $job->payload['name'] ?? null;
            $part = $job->payload['part'] ?? null;
            $declaredAt = $job->payload['declared_at'] ?? null;
            if (!\is_int($number) || !\is_string($email) || !\is_string($name) || !\is_int($declaredAt)) {
                $progress->done($job, JobOutcome::fail('The job does not hold a declaration.'));
                continue;
            }
            $mayMail = ($job->payload['mail'] ?? null) === true;
            try {
                if (\is_string($part)) {
                    $this->part($number, $email, $name, $part, $declaredAt, $mayMail);
                } else {
                    $this->returns->withdraw(new DeclareWithdrawal($number, $email, $name, $email, null, new \DateTimeImmutable('@' . $declaredAt), proven: false));
                }
                $progress->done($job);
            } catch (WithdrawalOrderNotFound|ReturnRuleViolation) {
                $this->unmatched(['order' => $number, 'email' => $email, 'name' => $name, 'part' => $part, 'declared_at' => $declaredAt, 'locale' => $job->payload['locale'] ?? null], $mayMail);
                $progress->done($job);
            } catch (\Throwable $e) {
                $this->logger->error('A withdrawal declared for order {order} could not be filed: {message}', ['order' => $number, 'message' => $e->getMessage(), 'exception' => $e]);
                $progress->done($job, JobOutcome::retry($e->getMessage()));
            }
        }

        return [];
    }

    public function shownPayload(array $payload): array
    {
        return array_intersect_key($payload, ['order' => true, 'declared_at' => true]);
    }

    public function shownKey(string $uniqueKey): string
    {
        return $uniqueKey;
    }

    public function describe(array $payload, ?string $uniqueKey): string
    {
        return \sprintf('Order #%s: withdrawal to file', \is_int($payload['order'] ?? null) ? $payload['order'] : '?');
    }

    /**
     * @throws WithdrawalOrderNotFound
     * @throws ReturnRuleViolation for an order that is closed, or has nothing left
     */
    private function part(int $number, string $email, string $name, string $part, int $declaredAt, bool $mayMail): void
    {
        if ($this->returns->withdrawable(new FindWithdrawableOrder($number, $email))->lines === []) {
            throw new ReturnRuleViolation('Nothing of this order is left to withdraw from.', 'orillacart_nothing_to_withdraw');
        }
        $this->orders->whileLocked($number, function () use ($number, $name, $part, $declaredAt, $mayMail): void {
            $this->orders->needsAttention($number, \sprintf('The customer withdrew from part of the order (declared by %s on %s): "%s". %s', $name, gmdate('Y-m-d H:i \U\T\C', $declaredAt), $part, Returns::UNPROVEN));
            if ($mayMail) {
                $token = $this->requests->token($number, $this->orders->order($number)->email, $declaredAt);
                $this->jobs->push(WithdrawalRequests::LINK_JOB, ['order' => $number, 'token' => $token, 'name' => $name, 'part' => $part]);
            }
        });
    }

    /** @param array<string, mixed> $declared */
    private function unmatched(array $declared, bool $mayMail): void
    {
        $jobs = [['key' => null, 'payload' => [...$declared, 'to_shop' => true]]];
        if ($mayMail) {
            $jobs[] = ['key' => null, 'payload' => [...$declared, 'to_shop' => false]];
        }
        $this->jobs->pushMany(WithdrawalRequests::UNMATCHED_JOB, $jobs);
    }
}
