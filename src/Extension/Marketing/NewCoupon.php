<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Marketing;

/** A coupon an add-on makes, such as one customer's code for one use (API 63). The shop makes its code, one nobody can guess. */
final readonly class NewCoupon
{
    /**
     * @param string    $madeBy      your add-on, as the owner knows it: up to 64 letters, digits, spaces and ".", "_", ":" or "-"
     * @param string    $amount      a percentage, or an amount in the shop's currency before tax: "10", "4.50"; not for free shipping
     * @param string    $prefix      what its code begins with, up to 20 letters, digits and dashes: "THANKS" for "THANKS-7KQ2M9XDFR"
     * @param string    $description what the shopper reads beside the discount; name nobody in it
     * @param int|null  $uses        how many orders may use it; null for any number
     * @param list<int> $productIds  only to these products and categories; none of either: to everything
     * @param list<int> $categoryIds
     * @param list<int> $groupIds    only for customers in one of these groups, logged in (API 65); none: everyone
     */
    public function __construct(
        public string $madeBy,
        public Discount $discount,
        public string $amount = '0',
        public string $prefix = '',
        public string $description = '',
        public ?\DateTimeImmutable $endsAt = null,
        public ?int $uses = 1,
        /** The smallest order it holds for, before tax. */
        public ?string $minSubtotal = null,
        public array $productIds = [],
        public array $categoryIds = [],
        public bool $excludeSaleItems = false,
        /** Whether it may be used with other codes that allow it. */
        public bool $combines = false,
        public bool $firstOrderOnly = false,
        public array $groupIds = [],
    ) {}
}
