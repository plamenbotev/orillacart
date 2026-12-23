<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Cart;

/** The shopper's cart as they see it (ShopperCart), at current prices, without shipping and taxes. Since version 45. */
final readonly class ShownCart
{
    /**
     * @param list<ShownCartLine> $lines
     * @param int                 $items     how many items the lines come to
     * @param string              $subtotal  before the cart's discounts: "42.00"
     * @param string|null         $currency  the shopper's; null for an empty cart
     * @param bool                $orderable whether it can be ordered as it is
     */
    public function __construct(
        public array $lines,
        public int $items,
        public string $subtotal,
        public ?string $currency,
        public bool $orderable,
    ) {}
}
