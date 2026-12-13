<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

/**
 * A refund PayPal took. Status is PayPal's: COMPLETED, PENDING, CANCELLED, FAILED.
 */
final readonly class PayPalRefund
{
    public function __construct(
        public string $id,
        public string $status,
        /** What it gave back, as PayPal says when asked; empty where the answer was to a refund just made. */
        public string $amount = '',
        public string $currency = '',
        /** The capture it gave money back from, and the id the shop sent with its request, as PayPal says when asked. */
        public string $captureId = '',
        public string $customId = '',
    ) {}
}
