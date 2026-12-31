<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Payment\Application\Dto\PaymentStartView;
use OrillaCart\Shared\Security\Shows;

/**
 * A placed order: where to send the customer next. With a redirect address the customer pays there first;
 * otherwise the receipt is next.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class PlacedOrderView
{
    public function __construct(
        public int $number,
        public string $status,
        public string $total,
        public string $receiptUrl,
        public ?string $redirectUrl,
        /** The provider opened a payment but the form could not be saved. Continue from this order's receipt. */
        public bool $paymentFormUnavailable = false,
    ) {}

    public static function forOrder(OrderView $order, string $receiptUrl, ?PaymentStartView $payment): self
    {
        return new self($order->number, $order->status, $order->total, $receiptUrl, $payment?->redirectUrl, $payment->formUnavailable ?? false);
    }
}
