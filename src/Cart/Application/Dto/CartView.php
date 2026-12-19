<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/**
 * The cart as the customer sees it: lines at current prices before tax, and the item count and subtotal.
 * Taxes and shipping depend on the address, so checkout adds them.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class CartView
{
    /**
     * @param list<CartLineView> $lines
     * @param list<string>       $refusals why add-ons' cart rules refuse the cart as a whole, for the customer
     */
    public function __construct(
        public array $lines,
        public int $items,
        public string $subtotal,
        public bool $orderable,
        public array $refusals = [],
        /** What the prices are in: the shopper's currency. Null for an empty cart. */
        public ?string $currency = null,
    ) {}

    public static function empty(): self
    {
        return new self([], 0, '0', false);
    }
}
