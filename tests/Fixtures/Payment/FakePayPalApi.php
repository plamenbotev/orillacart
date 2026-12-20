<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Application\Dto\PayPalAccount;
use OrillaCart\Payment\Application\Dto\PayPalCapture;
use OrillaCart\Payment\Application\Dto\PayPalNotification;
use OrillaCart\Payment\Application\Dto\PayPalOrder;
use OrillaCart\Payment\Application\Dto\PayPalOrderRequest;
use OrillaCart\Payment\Application\Dto\PayPalRefund;
use OrillaCart\Payment\Application\PayPal\PayPalApi;
use OrillaCart\Payment\Application\PayPal\PayPalRefused;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Tests\Fixtures\Outbound;

/**
 * Plays PayPal: records the orders asked for and answers captures as the test sets them up.
 */
final class FakePayPalApi implements PayPalApi
{
    /** @var list<PayPalOrderRequest> */
    public array $created = [];
    /** @var list<string> */
    public array $captured = [];
    public bool $reachable = true;
    /** What PayPal's library throws next, as a bug would: not the unavailable provider a gateway expects. */
    public ?\Throwable $breaks = null;
    public string $captureStatus = 'COMPLETED';
    public ?string $capturedAmount = null;
    public bool $signed = true;
    /** @var array<string, string> the certificates PayPal serves, as PEM, by address */
    public array $certificates = [];
    /** @var list<string> the request ids of the captures asked for */
    public array $captureRequests = [];
    /** @var list<string> the certificates the shop fetched */
    public array $fetchedCertificates = [];
    /** How many times the shop asked PayPal to verify a notification. */
    public int $verifications = 0;
    /** @var array<string, array{capture: string, amount: string, currency: string}> refunds taken, by request id */
    public array $refunds = [];
    /** PayPal's issue for the refunds it refuses next (REFUND_TIME_LIMIT_EXCEEDED), as it names it; null: it takes them. */
    public ?string $refuses = null;
    /** The HTTP status it refuses them with: 422 a no, 409 still working on the same request id. */
    public int $refusalStatus = 422;
    /** PayPal takes the refund but the answer is lost on the way. */
    public bool $answerLost = false;
    /** PayPal's status of the refunds it takes, and as it later tells of them: COMPLETED, PENDING, FAILED. */
    public string $refundStatus = 'COMPLETED';
    /** What PayPal says a refund gave back, asked about it. */
    public string $refundedAmount = '';
    public string $refundedCurrency = 'EUR';

    /** The capture PayPal says a refund asked about came from, and the id the shop sent with its request. */
    public string $refundedCapture = 'CAPTURE-PAYPAL-1';

    public string $refundedCustomId = '';
    /** @var array<string, string> what PayPal tells of an order when asked, by order id: CREATED, APPROVED... */
    public array $orderStatus = [];
    /** @var (\Closure(): void)|null what else happens while PayPal makes the order, such as a second submit */
    public ?\Closure $whileCreating = null;
    /** @var (\Closure(): void)|null what else happens while PayPal captures, such as its webhook arriving */
    public ?\Closure $whileCapturing = null;
    /** @var (\Closure(): void)|null what else happens while PayPal tells how an order stands, such as the customer's return capturing it */
    public ?\Closure $whileTelling = null;
    /** Where PayPal sends the buyer instead of its own page, such as an address that is not https. */
    public ?string $approveUrl = null;

    public function createOrder(PayPalAccount $account, PayPalOrderRequest $request): PayPalOrder
    {
        $this->reach();
        if ($this->whileCreating !== null) {
            ($this->whileCreating)();
        }
        $this->created[] = $request;
        $id = 'PAYPAL-' . \count($this->created);
        // As PayPal: the order is known from now on, awaiting the buyer, until a test says otherwise.
        $this->orderStatus[$id] ??= 'PAYER_ACTION_REQUIRED';

        return new PayPalOrder($id, $this->approveUrl ?? "https://www.sandbox.paypal.com/checkoutnow?token={$id}");
    }

    /** The buyer approves the order at PayPal, as coming back through its return link or its webhook says. */
    public function approve(string $orderId): void
    {
        if (($this->orderStatus[$orderId] ?? null) === 'PAYER_ACTION_REQUIRED') {
            $this->orderStatus[$orderId] = 'APPROVED';
        }
    }

    public function captureOrder(PayPalAccount $account, string $orderId, string $requestId): PayPalCapture
    {
        $this->reach();
        $this->captureRequests[] = $requestId;
        if ($this->whileCapturing !== null) {
            $while = $this->whileCapturing;
            $this->whileCapturing = null;
            $while();
        }
        // As PayPal (PLAN 1201): an order still awaiting the buyer is not captured (ORDER_NOT_APPROVED), which the
        // site reads as PayPal not paying it now.
        if (($this->orderStatus[$orderId] ?? null) === 'PAYER_ACTION_REQUIRED' && !\in_array($orderId, $this->captured, true)) {
            throw new PaymentProviderUnavailable('PayPal', "PayPal refused to capture order {$orderId} (422).");
        }
        $this->captured[] = $orderId;
        // As PayPal: a captured order is completed, whatever its capture's own status.
        if (isset($this->orderStatus[$orderId])) {
            $this->orderStatus[$orderId] = 'COMPLETED';
        }
        $index = (int) substr($orderId, \strlen('PAYPAL-')) - 1;
        $request = $this->created[$index] ?? throw new PaymentProviderUnavailable('PayPal', 'unknown order');

        return new PayPalCapture("CAPTURE-{$orderId}", $this->captureStatus, $this->capturedAmount ?? $request->amount, $request->currency, $orderId);
    }

    public function refundCapture(PayPalAccount $account, string $captureId, string $requestId, string $amount, string $currency, string $note): PayPalRefund
    {
        $this->reach();
        if ($this->refuses !== null) {
            throw new PayPalRefused($this->refusalStatus, $this->refuses, 'The requested action could not be performed, semantically incorrect, or failed business validation.');
        }
        // PayPal refunds once per request id.
        $this->refunds[$requestId] ??= ['capture' => $captureId, 'amount' => $amount, 'currency' => $currency];
        if ($this->answerLost) {
            throw new PaymentProviderUnavailable('PayPal', 'timed out');
        }

        return new PayPalRefund('REFUND-' . ((int) array_search($requestId, array_keys($this->refunds), true) + 1), $this->refundStatus);
    }

    public function checkCredentials(PayPalAccount $account): void
    {
        $this->reach();
        if ($account->clientSecret === 'wrong') {
            throw new PaymentProviderUnavailable('PayPal', 'PayPal refused the credentials (401); check the client ID and secret.');
        }
    }

    public function capture(PayPalAccount $account, string $captureId): PayPalCapture
    {
        $this->reach();
        $orderId = substr($captureId, \strlen('CAPTURE-'));
        $request = $this->created[(int) substr($orderId, \strlen('PAYPAL-')) - 1] ?? throw new PaymentProviderUnavailable('PayPal', 'unknown capture');

        return new PayPalCapture($captureId, $this->captureStatus, $this->capturedAmount ?? $request->amount, $request->currency, $orderId);
    }

    public function order(PayPalAccount $account, string $orderId): ?array
    {
        $this->reach();
        $status = $this->orderStatus[$orderId] ?? null;
        if ($this->whileTelling !== null) {
            $while = $this->whileTelling;
            $this->whileTelling = null;
            $while();
        }
        if ($status === null) {
            return null;
        }

        return ['status' => $status, 'capture' => \in_array($orderId, $this->captured, true) ? $this->capture($account, "CAPTURE-{$orderId}") : null];
    }

    public function refund(PayPalAccount $account, string $refundId): PayPalRefund
    {
        $this->reach();
        // One the shop asked for, as PayPal keeps it; any other as the test says.
        $requestId = array_keys($this->refunds)[(int) substr($refundId, \strlen('REFUND-')) - 1] ?? null;
        if (str_starts_with($refundId, 'REFUND-') && $requestId !== null) {
            $refund = $this->refunds[$requestId];

            return new PayPalRefund($refundId, $this->refundStatus, $refund['amount'], $refund['currency'], $refund['capture'], $requestId);
        }

        return new PayPalRefund($refundId, $this->refundStatus, $this->refundedAmount, $this->refundedCurrency, $this->refundedCapture, $this->refundedCustomId);
    }

    public function refundsOf(PayPalAccount $account, string $orderId): array
    {
        $this->reach();
        $ids = [];
        foreach (array_values($this->refunds) as $at => $refund) {
            if ($refund['capture'] === "CAPTURE-{$orderId}") {
                $ids[] = 'REFUND-' . ($at + 1);
            }
        }

        return $ids;
    }

    public function verifyNotification(PayPalAccount $account, PayPalNotification $notification): bool
    {
        $this->reach();
        ++$this->verifications;

        return $this->signed;
    }

    public function certificate(string $url): string
    {
        $this->reach();
        $this->fetchedCertificates[] = $url;

        return $this->certificates[$url] ?? throw new PaymentProviderUnavailable('PayPal', 'no certificate there');
    }

    private function reach(): void
    {
        Outbound::asked('PayPal');
        if ($this->breaks !== null) {
            throw $this->breaks;
        }
        if (!$this->reachable) {
            throw new PaymentProviderUnavailable('PayPal', 'connection refused');
        }
    }
}
