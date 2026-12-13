<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Application\Dto;

/**
 * An item of an order being priced, as coupons see it.
 */
final readonly class DiscountItem
{
    /**
     * @param string    $total       before tax
     * @param list<int> $categoryIds with those above them
     * @param list<int> $brandIds    with those above them
     */
    public function __construct(
        public int $productId,
        public int $quantity,
        public string $total,
        public bool $onSale = false,
        public array $categoryIds = [],
        public array $brandIds = [],
        /** Codes and automatic discounts may come off it: not when a price rule that set its price says so. */
        public bool $coupons = true,
        /** It counts towards the order's size, as coupons' minimum and maximum judge it: not an item a coupon gives, nor a gift card. */
        public bool $sized = true,
        /** The code of the coupon that gave it: no other coupon counts it, takes money off it or gives it. */
        public ?string $givenBy = null,
        /** As the shop sells it with nothing chosen that costs more (an option at a price, a paid personalisation): what a coupon gives free is the product so. */
        public bool $plain = true,
        /**
         * One of the shopper's own items its coupon made free, written as given by it: to the coupons before that
         * one, as it was when they were applied, an item bought.
         */
        public bool $own = false,
    ) {}
}
