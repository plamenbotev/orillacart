<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Cart;

/** One line of the shopper's cart (ShownCart). Since version 45. */
final readonly class ShownCartLine
{
    /**
     * @param int         $id         the line, for ShopperCart::change()
     * @param string      $type       "product", the shopper's; "given", by a discount; "add_on", kept by an add-on
     * @param string      $unitPrice  "12.50"
     * @param bool        $changeable whether its quantity is the shopper's to change
     * @param bool        $removable  whether the shopper may take it out
     * @param string|null $problem    why the cart cannot be ordered with it: "unavailable", "insufficient_stock",
     *                                "refused" or "changed"; null for none
     */
    public function __construct(
        public int $id,
        public string $type,
        public int $productId,
        public ?int $variationId,
        public ?string $sku,
        public string $name,
        public int $quantity,
        public string $unitPrice,
        public string $total,
        public bool $changeable,
        public bool $removable,
        public ?string $problem,
    ) {}
}
