<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Shared\Domain\Money;

/**
 * Money of an order given back as something to spend in the shop (GiftCardService::refundAsCredit()): who it goes
 * to and in what language, read whole from the order, so no caller leaves one out.
 */
final readonly class CreditRefund
{
    private function __construct(
        public int $orderId,
        public ?int $customerId,
        public string $email,
        public string $name,
        public Money $amount,
        public string $currency,
        public ?int $userId,
        public ?string $locale,
    ) {}

    /** @param int|null $userId who refunds it; null for the shop itself */
    public static function ofOrder(OrderView $order, Money $amount, ?int $userId): self
    {
        return new self($order->number, $order->customerId, $order->email, $order->billing->firstName, $amount, $order->currency, $userId, $order->locale);
    }
}
