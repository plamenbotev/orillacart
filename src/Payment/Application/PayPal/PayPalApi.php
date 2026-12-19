<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\PayPal;

use OrillaCart\Payment\Application\Dto\PayPalAccount;
use OrillaCart\Payment\Application\Dto\PayPalCapture;
use OrillaCart\Payment\Application\Dto\PayPalNotification;
use OrillaCart\Payment\Application\Dto\PayPalOrder;
use OrillaCart\Payment\Application\Dto\PayPalOrderRequest;
use OrillaCart\Payment\Application\Dto\PayPalRefund;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;

/**
 * PayPal's REST API (Orders v2 and webhook verification), as the PayPal gateway uses it.
 */
interface PayPalApi
{
    /**
     * @throws PaymentProviderUnavailable
     */
    public function createOrder(PayPalAccount $account, PayPalOrderRequest $request): PayPalOrder;

    /**
     * Captures an approved order; for an order captured before, returns that capture. PayPal captures once per
     * request id, so a capture asked for again (the customer's return and the webhook together) takes no more.
     *
     * @throws PaymentProviderUnavailable also when the order is not approved
     */
    public function captureOrder(PayPalAccount $account, string $orderId, string $requestId): PayPalCapture;

    /**
     * Refunds part or all of a capture. PayPal refunds once per request id, however often it is sent.
     *
     * @param string $amount formatted with the currency's decimals
     *
     * @throws PayPalRefused              PayPal answered about the request: a no, such as for more than is left, or
     *                                    still working on the same request id (409)
     * @throws PaymentProviderUnavailable
     */
    public function refundCapture(PayPalAccount $account, string $captureId, string $requestId, string $amount, string $currency, string $note): PayPalRefund;

    /**
     * The ids of the refunds made of an order's captures, as PayPal lists them on the order; none for an order
     * PayPal no longer knows.
     *
     * @return list<string>
     *
     * @throws PaymentProviderUnavailable
     */
    public function refundsOf(PayPalAccount $account, string $orderId): array;

    /**
     * Gets a token with the account's keys, to show they work.
     *
     * @throws PaymentProviderUnavailable when PayPal refuses them or cannot be reached
     */
    public function checkCredentials(PayPalAccount $account): void;

    /**
     * How a capture stands now.
     *
     * @throws PaymentProviderUnavailable
     */
    public function capture(PayPalAccount $account, string $captureId): PayPalCapture;

    /**
     * How an order stands now: its status, and its capture once captured; null for an order PayPal no longer
     * knows (one never approved expires).
     *
     * @return array{status: string, capture: ?PayPalCapture}|null
     *
     * @throws PaymentProviderUnavailable
     */
    public function order(PayPalAccount $account, string $orderId): ?array;

    /**
     * How a refund stands now.
     *
     * @throws PaymentProviderUnavailable
     */
    public function refund(PayPalAccount $account, string $refundId): PayPalRefund;

    /**
     * Whether PayPal signed this webhook call for the account's webhook.
     *
     * @throws PaymentProviderUnavailable
     */
    public function verifyNotification(PayPalAccount $account, PayPalNotification $notification): bool;

    /**
     * The certificate PayPal signs webhooks with, as PEM, from an address on PayPal's own hosts that the caller
     * checked. Kept for a day, so a webhook is verified without asking PayPal anything.
     *
     * @throws PaymentProviderUnavailable when it cannot be had
     */
    public function certificate(string $url): string;
}
