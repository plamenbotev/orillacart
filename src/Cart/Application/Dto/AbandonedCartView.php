<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application\Dto;

use OrillaCart\Cart\Domain\AbandonedCart;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * A cart left at checkout, for the report. Its email is a person's, so it is for staff who may look at customers
 * (design 78); the others see the cart without it.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class AbandonedCartView
{
    public function __construct(
        public int $id,
        public string $abandonedAt,
        public ?int $customerId,
        #[Shows(Capability::VIEW_CUSTOMERS)]
        public ?string $email,
        public int $items,
        public string $subtotal,
        public ?string $remindedAt,
        public ?int $orderId,
        public ?string $orderTotal,
    ) {}

    public static function of(AbandonedCart $left): self
    {
        return new self(
            $left->id(),
            $left->abandonedAt()->format(\DATE_ATOM),
            $left->customerId(),
            $left->email(),
            $left->items(),
            $left->subtotal(),
            $left->remindedAt()?->format(\DATE_ATOM),
            $left->orderId(),
            $left->orderTotal(),
        );
    }

    /** The same cart without whose it was, for staff who may not look at customers. */
    public function withoutEmail(): self
    {
        return new self($this->id, $this->abandonedAt, $this->customerId, null, $this->items, $this->subtotal, $this->remindedAt, $this->orderId, $this->orderTotal);
    }
}
