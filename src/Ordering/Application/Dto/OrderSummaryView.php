<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * An order as a list shows it.
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class OrderSummaryView
{
    public function __construct(
        public int $number,
        public string $status,
        public string $customer,
        public string $email,
        public ?int $customerId,
        public int $items,
        public string $total,
        public string $currency,
        public string $paymentName,
        public string $placedAt,
        /** The shop has to look at it; for the shop only. */
        public bool $needsAttention = false,
        /** The money came, whether or not it was given back since: such an order stays for the books. */
        public bool $paid = false,
        /** Placed to try the shop out (design 62). */
        public bool $test = false,
        /** Where it came from, as "kind:name" (OrderSource), such as the AI agent that prepared it; for the shop only. */
        public ?string $source = null,
    ) {}

    public static function fromOrder(Order $order, bool $forShop = false): self
    {
        return new self(
            $order->id(),
            $order->status()->value,
            trim($order->billing()->firstName() . ' ' . $order->billing()->lastName()),
            $order->email(),
            $order->customerId(),
            array_sum(array_map(static fn($line): int => $line->quantity(), $order->lines())),
            (string) $order->total(),
            $order->currency(),
            $forShop ? $order->shopPaymentName() : $order->paymentName(),
            $order->placedAt()->format(\DATE_ATOM),
            $forShop && $order->attention() !== null,
            $order->paidAt() !== null,
            test: $order->isTest(),
            source: $forShop ? $order->source() : null,
        );
    }
}
