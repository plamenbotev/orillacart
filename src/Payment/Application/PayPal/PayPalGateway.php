<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\PayPal;

use OrillaCart\Extension\Payment\ChecksPayments;
use OrillaCart\Extension\Payment\ChecksRefunds;
use OrillaCart\Extension\Payment\ClosesPayments;
use OrillaCart\Extension\Payment\FindsRefunds;
use OrillaCart\Extension\Payment\HandlesReturns;
use OrillaCart\Extension\Payment\InvalidNotification;
use OrillaCart\Extension\Payment\NamesAccounts;
use OrillaCart\Extension\Payment\NamesNotifiedEvents;
use OrillaCart\Extension\Payment\NamesNotifiedPayments;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Payment\PaymentGateway;
use OrillaCart\Extension\Payment\PaymentItem;
use OrillaCart\Extension\Payment\PaymentOutcome;
use OrillaCart\Extension\Payment\PaymentReturn;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\PaymentStart;
use OrillaCart\Extension\Payment\RefundRefused;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\Payment\RefundResult;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\TestsSettings;
use OrillaCart\Payment\Application\Dto\PayPalAccount;
use OrillaCart\Payment\Application\Dto\PayPalCapture;
use OrillaCart\Payment\Application\Dto\PayPalNotification;
use OrillaCart\Payment\Application\Dto\PayPalOrderRequest;
use OrillaCart\Payment\Application\Dto\PayPalRefund;
use OrillaCart\Payment\Application\PaymentUrls;
use OrillaCart\Payment\Application\ProviderAnswer;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Http\Security\RateLimiter;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * PayPal Checkout through the Orders API v2: the shop creates a PayPal order for the amount, the customer
 * approves it at PayPal and comes back, and the shop captures it. The ids PayPal keeps (the request ids it takes
 * a call once for, the invoice id it refuses twice) carry the site's mark, so a staging copy on the same account
 * never collides with the shop. A webhook verified against PayPal's certificate settles payments whose
 * customer never came back, and tells of refunds made in PayPal's own dashboard. Refunds go back to the capture. Built on the extension API, as an add-on's gateway would be.
 */
final readonly class PayPalGateway implements PaymentGateway, NamesAccounts, HandlesReturns, NamesNotifiedPayments, NamesNotifiedEvents, ChecksPayments, ChecksRefunds, FindsRefunds, TestsSettings, ClosesPayments
{
    public const string ID = 'paypal';

    /** Currencies PayPal accepts, with the decimals it allows in amounts. */
    private const array CURRENCIES = [
        'AUD' => 2, 'BRL' => 2, 'CAD' => 2, 'CNY' => 2, 'CZK' => 2, 'DKK' => 2, 'EUR' => 2, 'HKD' => 2, 'HUF' => 0,
        'ILS' => 2, 'JPY' => 0, 'MYR' => 2, 'MXN' => 2, 'TWD' => 0, 'NZD' => 2, 'NOK' => 2, 'PHP' => 2, 'PLN' => 2,
        'GBP' => 2, 'SGD' => 2, 'SEK' => 2, 'CHF' => 2, 'THB' => 2, 'USD' => 2,
    ];

    public function __construct(
        private PayPalApi $api,
        private PaymentUrls $urls,
        private RateLimiter $limits,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {}

    public function id(): string
    {
        return self::ID;
    }

    public function defaultName(): string
    {
        return 'PayPal';
    }

    public function settings(): array
    {
        return [
            new Setting('client_id', 'Client ID', required: true, help: 'From your REST app at developer.paypal.com.'),
            new Setting('client_secret', 'Secret', Setting::SECRET, required: true, goesWith: ['client_id']),
            new Setting('sandbox', 'Sandbox', Setting::BOOLEAN, help: 'Take test payments with sandbox credentials.'),
            new Setting('webhook_id', 'Webhook ID', help: 'Needed for live payments. PayPal tells the shop of payments of customers who close the window before coming back, of reviews, refunds made at PayPal, reversals and disputes. Subscribe the webhook to the shop\'s webhook address with all events.'),
        ];
    }

    public function notReady(Settings $settings, string $currency, int $decimals): ?string
    {
        $account = self::credentials($settings);

        return match (true) {
            $account->clientId === '' || $account->clientSecret === '' => 'Enter the client ID and secret.',
            // Live payments need the webhook: without it the shop hears of reversals and disputes from nobody.
            !$account->sandbox && $account->webhookId === '' => 'Enter the webhook ID: live payments need it.',
            !isset(self::CURRENCIES[$currency]) => "PayPal does not take {$currency}.",
            $decimals > self::CURRENCIES[$currency] => \sprintf('PayPal takes amounts in %s with %d decimals; set the shop’s price decimals to %d.', $currency, self::CURRENCIES[$currency], self::CURRENCIES[$currency]),
            default => null,
        };
    }

    public function start(PaymentSession $session, Settings $settings): PaymentStart
    {
        $amount = Money::of($session->amount);
        $decimals = self::CURRENCIES[$session->currency] ?? throw new ProviderUnavailable('PayPal', "PayPal does not take {$session->currency}.");
        if (!$amount->rounded($decimals)->equals($amount)) {
            throw new ProviderUnavailable('PayPal', "The amount {$amount} has more decimals than PayPal takes in {$session->currency}.");
        }

        $breakdown = $session->breakdown;
        $parts = $breakdown === null ? [] : ['itemTotal' => $breakdown->itemTotal, 'tax' => $breakdown->tax, 'shipping' => $breakdown->shipping, 'discount' => $breakdown->discount, 'handling' => $breakdown->handling];
        foreach ($session->items as $item) {
            $parts[] = $item->unitAmount;
        }
        // The shop's decimals are never more than PayPal's (notReady), but an add-on's session might be.
        $fits = array_all($parts, static fn(string $part): bool => Money::of($part)->rounded($decimals)->equals(Money::of($part)));
        $site = $this->site();
        $order = $this->call(fn() => $this->api->createOrder(self::credentials($settings), new PayPalOrderRequest(
            "orillacart-{$site}-payment-{$session->paymentId}",
            "orillacart-{$site}-{$session->orderNumber}-{$session->paymentId}",
            (string) $session->orderNumber,
            self::description($session),
            $amount->format($decimals),
            $session->currency,
            $session->returnUrl,
            $session->cancelUrl,
            $fits && $breakdown !== null ? array_map(static fn(PaymentItem $item): array => [
                'name' => mb_substr($item->name, 0, 127),
                'sku' => $item->sku === null ? null : mb_substr($item->sku, 0, 127),
                'quantity' => $item->quantity,
                'unitAmount' => Money::of($item->unitAmount)->format($decimals),
            ], $session->items) : [],
            $fits && $breakdown !== null ? [
                'itemTotal' => Money::of($breakdown->itemTotal)->format($decimals),
                'tax' => Money::of($breakdown->tax)->format($decimals),
                'shipping' => Money::of($breakdown->shipping)->format($decimals),
                'discount' => Money::of($breakdown->discount)->format($decimals),
                'handling' => Money::of($breakdown->handling)->format($decimals),
            ] : null,
            $session->shipTo,
        )));

        return PaymentStart::redirect($order->approveUrl, $order->id);
    }

    /** What PayPal's page calls the payment: the order, with the tax inside its amount when that fits PayPal's 127 characters. */
    private static function description(PaymentSession $session): string
    {
        $order = "Order #{$session->orderNumber}";
        $described = $session->includedTax === null ? $order : "{$order}. {$session->includedTax}";

        return mb_strlen($described) > 127 ? $order : $described;
    }

    /** PayPal adds its order id as "token". */
    public function reference(PaymentReturn $return): ?string
    {
        $token = $return->query['token'] ?? '';

        return $token === '' ? null : $token;
    }

    /**
     * A customer who approved is captured now; when PayPal cannot be reached, the webhook settles the payment.
     * Coming back to the cancel address cancels only what PayPal says was never approved: one who approved in
     * another tab, then came back from the first, has paid.
     */
    public function returned(#[\SensitiveParameter] string $token, PaymentReturn $return, Settings $settings): PaymentOutcome
    {
        if ($return->cancelled) {
            try {
                $order = $this->api->order(self::credentials($settings), $token);
            } catch (PaymentProviderUnavailable) {
                return PaymentOutcome::pending($token);
            }

            return match (true) {
                $order === null, \in_array($order['status'], ['CREATED', 'PAYER_ACTION_REQUIRED', 'VOIDED'], true) => PaymentOutcome::cancelled($token),
                default => $this->check($token, null, $settings),
            };
        }
        try {
            return self::outcome($token, $this->capture(self::credentials($settings), $token));
        } catch (PaymentProviderUnavailable) {
            return PaymentOutcome::pending($token);
        }
    }

    public function refund(RefundRequest $request, Settings $settings): RefundResult
    {
        if ($request->transactionId === null || $request->transactionId === '') {
            throw new RefundRefused('PayPal has no capture for this payment to refund.');
        }
        $decimals = self::CURRENCIES[$request->currency] ?? throw new RefundRefused("PayPal does not take {$request->currency}.");
        $amount = Money::of($request->amount);
        if (!$amount->rounded($decimals)->equals($amount)) {
            throw new RefundRefused("The amount {$amount} has more decimals than PayPal takes in {$request->currency}.");
        }
        try {
            $refund = $this->call(fn() => $this->api->refundCapture(self::credentials($settings), $request->transactionId, $request->id, $amount->format($decimals), $request->currency, $request->reason));
        } catch (PayPalRefused $e) {
            throw new RefundRefused(match ($e->issue) {
                'CAPTURE_FULLY_REFUNDED' => 'The payment was refunded in full already.',
                'REFUND_AMOUNT_EXCEEDED' => 'The amount is more than is left of the payment.',
                'REFUND_TIME_LIMIT_EXCEEDED' => 'The payment is too old to refund through PayPal.',
                'INSUFFICIENT_FUNDS' => 'The PayPal account does not have the money to refund.',
                '' => $e->getMessage(),
                default => $e->issue,
            }, 0, $e);
        }

        return self::refundResult($refund);
    }

    /**
     * Among the refunds PayPal lists on the payment's order, the one sent with the shop's id for it (its custom id).
     */
    public function findRefund(RefundRequest $request, Settings $settings): ?RefundResult
    {
        $order = $request->reference;
        if ($order === null || $order === '') {
            return null;
        }
        $account = self::credentials($settings);
        foreach ($this->call(fn(): array => $this->api->refundsOf($account, $order)) as $id) {
            $refund = $this->call(fn(): PayPalRefund => $this->api->refund($account, $id));
            if ($refund->customId === $request->id) {
                return self::refundResult($refund);
            }
        }

        return null;
    }

    /**
     * The shop takes PayPal's money itself (a capture), and never for a payment it closed: closed while nothing was
     * captured, the order not yet completed at PayPal. An order PayPal no longer knows ran out.
     */
    public function close(string $reference, Settings $settings): bool
    {
        $order = $this->call(fn(): ?array => $this->api->order(self::credentials($settings), $reference));

        return $order === null || (\in_array($order['status'], ['CREATED', 'SAVED', 'APPROVED', 'PAYER_ACTION_REQUIRED', 'VOIDED'], true) && $order['capture'] === null);
    }

    public function check(string $reference, ?string $transactionId, Settings $settings): PaymentOutcome
    {
        $account = self::credentials($settings);
        if ($transactionId !== null && $transactionId !== '') {
            return self::outcome($reference, $this->call(fn(): PayPalCapture => $this->api->capture($account, $transactionId)));
        }
        $order = $this->call(fn(): ?array => $this->api->order($account, $reference));

        return match (true) {
            // Never approved, and expired since.
            $order === null, $order['status'] === 'VOIDED' => PaymentOutcome::cancelled($reference),
            $order['status'] === 'APPROVED' => self::outcome($reference, $this->call(fn(): PayPalCapture => $this->capture($account, $reference))),
            $order['capture'] !== null => self::outcome($reference, $order['capture']),
            default => PaymentOutcome::pending($reference),
        };
    }

    public function checkRefund(string $reference, Settings $settings): RefundResult
    {
        return self::refundResult($this->call(fn(): PayPalRefund => $this->api->refund(self::credentials($settings), $reference)));
    }

    /**
     * How a refund PayPal made stands, however the shop learnt of it: done, still on its way, or given up.
     *
     * @throws RefundRefused for one PayPal gave up on
     */
    private static function refundResult(PayPalRefund $refund): RefundResult
    {
        return match ($refund->status) {
            'COMPLETED' => RefundResult::done($refund->id),
            'CANCELLED', 'FAILED' => throw new RefundRefused("PayPal gave up on the refund: {$refund->status}."),
            default => RefundResult::pending($refund->id),
        };
    }

    /**
     * An approved order is captured when its notification comes: only for PayPal orders this shop started.
     */
    public function eventId(Notification $notification): ?string
    {
        $event = json_decode($notification->body, true);

        return \is_array($event) && \is_string($event['id'] ?? null) && $event['id'] !== '' ? $event['id'] : null;
    }

    public function paymentReference(Notification $notification): ?string
    {
        $event = json_decode($notification->body, true);
        if (!\is_array($event) || ($event['event_type'] ?? null) !== 'CHECKOUT.ORDER.APPROVED') {
            return null;
        }
        $resource = \is_array($event['resource'] ?? null) ? $event['resource'] : [];

        return self::text($resource, 'id');
    }

    public function notified(Notification $notification, Settings $settings): ?PaymentOutcome
    {
        $account = self::credentials($settings);
        $this->verify($notification, $account);
        $event = json_decode($notification->body, true);
        $type = \is_array($event) && \is_string($event['event_type'] ?? null) ? $event['event_type'] : '';
        $resource = \is_array($event) && \is_array($event['resource'] ?? null) ? $event['resource'] : [];

        if ($type === 'CHECKOUT.ORDER.APPROVED') {
            $orderId = self::text($resource, 'id');

            return $orderId === '' ? null : self::outcome($orderId, $this->call(fn(): PayPalCapture => $this->capture($account, $orderId)));
        }
        if ($type === 'PAYMENT.CAPTURE.REVERSED') {
            $supplementary = \is_array($resource['supplementary_data'] ?? null) ? $resource['supplementary_data'] : [];
            $related = \is_array($supplementary['related_ids'] ?? null) ? $supplementary['related_ids'] : [];
            $captureId = self::text($resource, 'id');
            $orderId = self::text($related, 'order_id');
            // A capture PayPal knows, of the order named: the notification's word alone puts no payment in question.
            if ($captureId === '' || !$this->isCaptureOf($account, $captureId, $orderId)) {
                return null;
            }

            return PaymentOutcome::disputed($orderId, 'PayPal reversed the payment, as for a chargeback the customer\'s bank made.', $captureId);
        }
        if (str_starts_with($type, 'CUSTOMER.DISPUTE.')) {
            $disputed = \is_array($resource['disputed_transactions'] ?? null) && \is_array($resource['disputed_transactions'][0] ?? null) ? $resource['disputed_transactions'][0] : [];
            $captureId = self::text($disputed, 'seller_transaction_id');
            $what = match ($type) {
                'CUSTOMER.DISPUTE.CREATED' => 'The customer opened a dispute at PayPal',
                'CUSTOMER.DISPUTE.RESOLVED' => 'The dispute at PayPal was resolved',
                default => 'The dispute at PayPal changed',
            };
            // PayPal's own words for why and how it stands (MERCHANDISE_OR_SERVICE_NOT_RECEIVED, OPEN), and nothing
            // else a notification may carry there; of a capture PayPal knows.
            $word = static fn(string $text): string => preg_match('/^[A-Z][A-Z_]{0,63}$/D', $text) === 1 ? $text : '';
            $reason = trim($word(self::text($resource, 'reason')) . ' ' . $word(self::text($resource, 'status')));
            if ($captureId === '' || !$this->isCaptureOf($account, $captureId, '')) {
                return null;
            }

            return PaymentOutcome::disputed('', $reason === '' ? "{$what}." : "{$what} ({$reason}).", $captureId);
        }
        if ($type === 'PAYMENT.CAPTURE.REFUNDED') {
            // The resource is the refund. Only its id is taken from the notification: whether it is done, how much
            // it gave back, from which capture and of which order are PayPal's to tell when asked, as for money
            // taken. A real refund named with another order's capture would otherwise be counted there.
            $refundId = self::text($resource, 'id');
            if (!\in_array(self::text($resource, 'status'), ['', 'COMPLETED'], true)) {
                // Not done yet: the shop asks again later, and records it once it is.
                return null;
            }
            if ($refundId === '') {
                return null;
            }
            $refund = $this->call(fn(): PayPalRefund => $this->api->refund($account, $refundId));
            if ($refund->id !== $refundId || $refund->status !== 'COMPLETED' || $refund->amount === '' || $refund->captureId === '') {
                return null;
            }
            $capture = $this->call(fn(): PayPalCapture => $this->api->capture($account, $refund->captureId));
            if ($capture->id !== $refund->captureId || $capture->orderId === '') {
                return null;
            }

            return PaymentOutcome::refunded($capture->orderId, $refundId, $refund->amount, $refund->currency, $refund->captureId, $refund->customId === '' ? null : $refund->customId);
        }
        if (str_starts_with($type, 'PAYMENT.CAPTURE.')) {
            $supplementary = \is_array($resource['supplementary_data'] ?? null) ? $resource['supplementary_data'] : [];
            $related = \is_array($supplementary['related_ids'] ?? null) ? $supplementary['related_ids'] : [];
            $orderId = self::text($related, 'order_id');
            $amount = \is_array($resource['amount'] ?? null) ? $resource['amount'] : [];
            // Money is counted as PayPal says when asked, not as the notification says: its signature covers a
            // checksum of the body only, which another body can be made to share.
            // Whatever it says became of the payment (taken, held, refused): the capture is PayPal's to tell, and one
            // that names no order, or another, is none of this order's.
            $captureId = self::text($resource, 'id');
            if ($orderId === '' || $captureId === '') {
                return null;
            }
            $capture = $this->call(fn(): PayPalCapture => $this->api->capture($account, $captureId));

            return $capture->orderId !== $orderId ? null : self::outcome($orderId, $capture);
        }

        return null;
    }

    /** Whether PayPal knows the capture, as one of the order named (of any order, where the notification names none). */
    private function isCaptureOf(PayPalAccount $account, string $captureId, string $orderId): bool
    {
        $capture = $this->call(fn(): PayPalCapture => $this->api->capture($account, $captureId));

        return $capture->id === $captureId && $capture->orderId !== '' && ($orderId === '' || $capture->orderId === $orderId);
    }

    /** Sandbox or live, and whose app: a payment is asked about, and refunded, only there. */
    public function account(Settings $settings): string
    {
        $account = self::credentials($settings);

        return ($account->sandbox ? 'sandbox:' : 'live:') . $account->clientId;
    }

    /** Gets a token with the keys: PayPal's own answer when it refuses them. */
    public function test(Settings $settings): ?string
    {
        $account = self::credentials($settings);
        if ($account->clientId === '' || $account->clientSecret === '') {
            return 'Enter the client ID and secret.';
        }
        try {
            $this->api->checkCredentials($account);
        } catch (PaymentProviderUnavailable $e) {
            return $e->detail !== '' ? $e->detail : $e->getMessage();
        }

        return null;
    }

    public static function credentials(Settings $settings): PayPalAccount
    {
        return new PayPalAccount(trim($settings->text('client_id')), trim($settings->text('client_secret')), $settings->flag('sandbox'), trim($settings->text('webhook_id')));
    }

    /**
     * Whether PayPal sent the webhook for this shop's webhook id. Headers not in PayPal's shape are refused before
     * anything is asked; the signature is verified against PayPal's certificate, kept a day, so a webhook costs no
     * call to PayPal. Only a certificate that does not look like PayPal's has the shop ask PayPal to verify, a
     * few dozen times an hour for the whole site; past that the webhook waits, and PayPal sends it again.
     *
     * @throws InvalidNotification when PayPal did not send it
     * @throws ProviderUnavailable when it cannot be told now
     */
    private function verify(Notification $notification, PayPalAccount $account): void
    {
        $now = $this->clock->now();
        $signature = $account->webhookId === '' ? null : PayPalWebhookSignature::of($notification->headers, $now, $account->sandbox);
        if ($signature === null) {
            $this->refuse($account->webhookId === '' ? 'no webhook ID is set' : 'its headers are not as PayPal sends them');
        }
        try {
            $verified = $signature->verify($this->api->certificate($signature->certificateUrl), $account->webhookId, $notification->body, $now, $account->sandbox);
        } catch (PaymentProviderUnavailable) {
            $verified = null;
        }
        if ($verified === null) {
            if ($this->limits->hit('paypal_verifications', 'site') !== null) {
                throw new ProviderUnavailable('PayPal', 'Too many webhooks were sent to PayPal to verify lately; PayPal sends this one again.');
            }
            $verified = $this->call(fn(): bool => $this->api->verifyNotification($account, new PayPalNotification($notification->headers, $notification->body)));
        }
        if (!$verified) {
            $this->refuse('PayPal did not sign it for this shop\'s webhook ID');
        }
    }

    /**
     * Refuses a webhook, telling the log why in the same few words each time, and not past a few an hour.
     *
     * @throws InvalidNotification always
     */
    private function refuse(string $why): never
    {
        if ($this->limits->hit('paypal_refused_notifications', 'site') === null) {
            $this->logger->warning('A PayPal webhook was refused: {why}.', ['why' => $why]);
        }

        throw new InvalidNotification('The notification is not signed by PayPal for this shop.');
    }

    /** Captures once: the customer's return and the webhook together take the money once. */
    private function capture(PayPalAccount $account, string $orderId): PayPalCapture
    {
        return $this->api->captureOrder($account, $orderId, "orillacart-{$this->site()}-capture-{$orderId}");
    }

    /** The site's mark: its webhook address, which differs between the shop and a copy of it, hashed. */
    private function site(): string
    {
        return substr(hash('sha256', $this->urls->notificationUrl(self::ID)), 0, 12);
    }

    private static function outcome(string $orderId, PayPalCapture $capture): PaymentOutcome
    {
        return match ($capture->status) {
            'COMPLETED' => PaymentOutcome::completed($orderId, $capture->id, $capture->amount, $capture->currency),
            'PENDING' => PaymentOutcome::held($orderId, $capture->id),
            'DECLINED', 'FAILED' => PaymentOutcome::failed($orderId, $capture->id === '' ? null : $capture->id),
            default => PaymentOutcome::pending($orderId),
        };
    }

    /**
     * Runs a call to PayPal: the one place its answers are sorted (ProviderAnswer). PayPal away, busy, or still
     * working on the same request id is ProviderUnavailable, and what was asked waits to be asked again; a refusal
     * stays a PayPalRefused, for the caller to say what it means for what it asked.
     *
     * @template T
     *
     * @param \Closure(): T $call
     *
     * @return T
     *
     * @throws ProviderUnavailable
     * @throws PayPalRefused only for a refusal
     */
    private function call(\Closure $call): mixed
    {
        try {
            return $call();
        } catch (PaymentProviderUnavailable $e) {
            throw new ProviderUnavailable('PayPal', $e->detail, $e);
        } catch (PayPalRefused $e) {
            $answer = ProviderAnswer::of($e->status);
            if ($answer === ProviderAnswer::Refused) {
                throw $e;
            }

            throw new ProviderUnavailable('PayPal', $answer->why('PayPal') . ' ' . $e->getMessage(), $e);
        }
    }

    /**
     * @param array<mixed> $data
     */
    private static function text(array $data, string $key): string
    {
        return \is_string($data[$key] ?? null) ? $data[$key] : '';
    }
}
