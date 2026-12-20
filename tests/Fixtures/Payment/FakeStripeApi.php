<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\ProviderAnswer;
use OrillaCart\Payment\Application\Stripe\StripeApi;
use OrillaCart\Payment\Application\Stripe\StripeRefused;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Tests\Fixtures\Outbound;
use Psr\Clock\ClockInterface;

/**
 * Plays Stripe: opens Checkout Sessions, which the test pays or lets lapse, and takes refunds. As Stripe, it answers
 * a refund asked again under the same idempotency key as it did the first time, for a day, and forgets the key then.
 */
final class FakeStripeApi implements StripeApi
{
    /** How long Stripe keeps an idempotency key. */
    public const int KEPT_HOURS = 24;

    /** @var list<array{method: string, path: string, params: array<string, mixed>, key: ?string}> every request, in order */
    public array $requests = [];
    /** @var array<string, array<string, mixed>> the sessions opened, by id */
    public array $sessions = [];
    /** How many sessions Stripe opened. */
    private int $opened = 0;
    /** @var array<string, array<string, mixed>> the refunds taken, by id */
    public array $refunds = [];
    public bool $reachable = true;
    /** @var array<string, string> the account each secret key is of; any other key is of acct_1TestShop */
    public array $accounts = [];
    /** @var array{request: string, code: string, message: string, status?: int}|null Stripe refusing the next requests of a kind ("POST /v1/refunds"): its code and message, and the HTTP status (400 unless given) */
    public ?array $refuses = null;
    /** Stripe takes the next refunds, but the answer is lost on the way. */
    public bool $answerLost = false;
    /** @var array<string, array{refund: string, at: \DateTimeImmutable}> the refunds' idempotency keys Stripe keeps */
    private array $keys = [];

    public function __construct(private readonly ?ClockInterface $clock = null) {}
    /** Stripe's status of the refunds it takes: succeeded, pending, failed. */
    public string $refundStatus = 'succeeded';

    public function request(string $secretKey, string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        $this->requests[] = ['method' => $method, 'path' => $path, 'params' => $params, 'key' => $idempotencyKey];
        Outbound::asked("Stripe ({$method} {$path})");
        if (!$this->reachable) {
            throw new PaymentProviderUnavailable('Stripe', 'Stripe could not be reached.');
        }
        if ($this->refuses !== null && $this->refuses['request'] === "{$method} {$path}") {
            // As the site's client reads Stripe's answer: busy, failing or the key refused is not a no, but not now.
            $status = $this->refuses['status'] ?? 400;
            if (ProviderAnswer::of($status, $this->refuses['code']) === ProviderAnswer::NotNow) {
                throw new PaymentProviderUnavailable('Stripe', "Stripe answered {$status}: {$this->refuses['message']}");
            }

            throw new StripeRefused($this->refuses['message'], $this->refuses['code'], $status);
        }
        if ($method === 'POST' && $path === '/v1/checkout/sessions') {
            $id = 'cs_test_' . ++$this->opened;
            /** @var list<array{quantity: int, price_data: array{currency: string, unit_amount: int}}> $lines */
            $lines = $params['line_items'];
            $total = array_sum(array_map(static fn(array $line): int => $line['price_data']['unit_amount'] * $line['quantity'], $lines));
            $this->sessions[$id] = ['id' => $id, 'object' => 'checkout.session', 'status' => 'open', 'payment_status' => 'unpaid', 'amount_total' => $total, 'currency' => $lines[0]['price_data']['currency'], 'payment_intent' => null, 'url' => "https://checkout.stripe.com/c/pay/{$id}"];

            return $this->sessions[$id];
        }
        if (preg_match('#^/v1/checkout/sessions/(cs_[^/]+)(/expire)?$#', $path, $match) === 1) {
            $session = $this->sessions[$match[1]] ?? throw new StripeRefused("No such checkout.session: '{$match[1]}'", 'resource_missing', 404);
            if (($match[2] ?? '') === '/expire') {
                if ($session['status'] !== 'open') {
                    throw new StripeRefused('Only Checkout Sessions with a status in [open] can be expired.', '');
                }
                $this->sessions[$match[1]]['status'] = 'expired';

                return $this->sessions[$match[1]];
            }

            return $session;
        }
        if ($method === 'POST' && $path === '/v1/refunds') {
            $now = $this->clock?->now() ?? new \DateTimeImmutable();
            $kept = $idempotencyKey === null ? null : ($this->keys[$idempotencyKey] ?? null);
            if ($kept !== null && $kept['at'] > $now->modify('-' . self::KEPT_HOURS . ' hours')) {
                $id = $kept['refund'];
            } else {
                $id = 're_' . (\count($this->refunds) + 1);
                $this->refunds[$id] = ['id' => $id, 'object' => 'refund', 'amount' => $params['amount'], 'currency' => 'eur', 'payment_intent' => $params['payment_intent'], 'status' => $this->refundStatus, 'metadata' => $params['metadata']];
                if ($idempotencyKey !== null) {
                    $this->keys[$idempotencyKey] = ['refund' => $id, 'at' => $now];
                }
            }
            if ($this->answerLost) {
                throw new PaymentProviderUnavailable('Stripe', 'Stripe could not be reached: timed out.');
            }

            return $this->refunds[$id];
        }
        if ($method === 'GET' && $path === '/v1/refunds') {
            return ['object' => 'list', 'data' => array_values(array_filter($this->refunds, static fn(array $refund): bool => $refund['payment_intent'] === ($params['payment_intent'] ?? null)))];
        }
        if (preg_match('#^/v1/refunds/(re_\w+)$#', $path, $match) === 1) {
            $this->refunds[$match[1]]['status'] = $this->refundStatus;

            return $this->refunds[$match[1]];
        }
        if ($method === 'GET' && $path === '/v1/account') {
            return ['id' => $this->accounts[$secretKey] ?? 'acct_1TestShop', 'object' => 'account'];
        }
        if ($path === '/v1/balance') {
            return ['object' => 'balance'];
        }

        throw new \LogicException("FakeStripeApi does not answer {$method} {$path}.");
    }

    /**
     * The customer finishes the session: paid by card, or by a bank debit still on its way (unpaid, processing).
     *
     * @return array<string, mixed> the session as Stripe now tells of it
     */
    public function complete(string $id, string $paymentStatus = 'paid', string $intentStatus = 'succeeded'): array
    {
        $this->sessions[$id]['status'] = 'complete';
        $this->sessions[$id]['payment_status'] = $paymentStatus;
        $this->sessions[$id]['payment_intent'] = ['id' => 'pi_' . substr($id, 8), 'status' => $intentStatus];

        return $this->sessions[$id];
    }
}
