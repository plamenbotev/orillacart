<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Application\Dto;

use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Coupons\Domain\CouponKind;
use OrillaCart\Shared\Validation\StaysWhenLeftOut;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Command: a coupon as the shop sets it up. Amounts are decimals; dates ISO 8601; empty means no rule. An
 * automatic discount needs no code: the shop gives it one of its own.
 */
final readonly class SaveCoupon
{
    public const string AMOUNT = '/^\d{1,11}(\.\d{1,4})?$/D';
    public const string AMOUNT_MESSAGE = 'Use an amount with up to four decimals, such as 19.90.';

    /**
     * @param list<string> $countries
     * @param list<int>    $productIds
     * @param list<int>    $categoryIds
     * @param list<int>    $brandIds
     * @param list<int>    $excludedProductIds
     * @param list<int>    $excludedCategoryIds
     * @param list<int>    $getProductIds       buy-get: the items given; none of these or the categories: the matching ones
     * @param list<int>    $getCategoryIds
     */
    public function __construct(
        #[Assert\Length(max: Coupon::MAX_CODE_LENGTH)]
        public string $code,
        #[Assert\Choice(callback: [CouponKind::class, 'values'])]
        public string $kind,
        #[Assert\Regex(self::AMOUNT, message: self::AMOUNT_MESSAGE)]
        public string $amount = '0',
        #[Assert\Length(max: 255)]
        public string $description = '',
        #[Assert\Regex(self::AMOUNT, message: self::AMOUNT_MESSAGE)]
        public ?string $cap = null,
        public bool $active = true,
        #[Assert\DateTime(format: \DATE_ATOM)]
        public ?string $startsAt = null,
        #[Assert\DateTime(format: \DATE_ATOM)]
        public ?string $endsAt = null,
        #[Assert\Regex(self::AMOUNT, message: self::AMOUNT_MESSAGE)]
        public ?string $minSubtotal = null,
        #[Assert\Regex(self::AMOUNT, message: self::AMOUNT_MESSAGE)]
        public ?string $maxSubtotal = null,
        #[Assert\PositiveOrZero]
        public int $minQuantity = 0,
        #[Assert\All([new Assert\Regex('/^[A-Z]{2}$/')])]
        #[Assert\Count(max: 300)]
        public array $countries = [],
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $productIds = [],
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $categoryIds = [],
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $brandIds = [],
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $excludedProductIds = [],
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $excludedCategoryIds = [],
        public bool $excludeSaleItems = false,
        public bool $combines = false,
        #[Assert\Positive]
        public ?int $usageLimit = null,
        #[Assert\Positive]
        public ?int $perCustomerLimit = null,
        public bool $firstOrderOnly = false,
        public bool $automatic = false,
        /** Buy-get: how many to buy, and how many given, each time. A free gift: how many of the gift. */
        #[Assert\Range(min: 0, max: 1000)]
        public int $buyQuantity = 0,
        #[Assert\Range(min: 0, max: 1000)]
        public int $getQuantity = 0,
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $getProductIds = [],
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $getCategoryIds = [],
        /** A free gift: the product given, one without variations or options. */
        #[Assert\Positive]
        public ?int $giftProductId = null,
        /** It comes off prices whose price rule keeps codes and automatic discounts out. */
        public bool $overridesPriceRules = false,
        /** Free shipping on every way to ship, express and abroad too; otherwise on the cheapest offered. */
        public bool $freeShippingEveryRate = false,
        /** A free gift, or buy-get giving its items free: the shop adds the items given to the cart itself. */
        public bool $addsItems = true,
        /**
         * Shown to shoppers: the promotion blocks tell of it, a code with the code to enter. Left out, an automatic
         * discount is shown and a code is not.
         */
        public ?bool $advertised = null,
        /**
         * Only for customers in one of these groups, logged in; empty: everyone.
         *
         * @var list<int>
         */
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $groupIds = [],
        /**
         * The description in the site's other languages, by field ("description") and locale; left out, the
         * translations stay as they are.
         *
         * @var array<string, array<string, string>>|null
         */
        #[Assert\All([new Assert\All([new Assert\Type('string')])])]
        #[StaysWhenLeftOut]
        public ?array $translations = null,
    ) {}
}
