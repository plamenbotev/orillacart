<?php

declare(strict_types=1);

namespace OrillaCart\Coupons\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;

/**
 * A code customers enter for a discount: what it takes off, on which items, when and for whom it holds, and
 * how often it may be used. Codes are compared without case. An automatic discount is one with no code to enter:
 * it applies wherever it holds, and customers see its description.
 *
 * Buy X, get Y: each time the order has the items to buy and the items to give, the items given come a
 * percentage off; the dearest matching items count as bought and the cheapest as given. A free gift is a product
 * the order gets for nothing once the rest of it holds: checkout adds it, or makes the one in the cart free.
 *
 * Shown to shoppers (advertised), the promotion blocks tell of it: what it gives, and what the cart still needs
 * for it (progress()), by the same rules checkout applies it by.
 */
#[ORM\Entity]
#[ORM\Table(name: 'coupons')]
#[ORM\UniqueConstraint(name: 'coupon_code', columns: ['code'])]
#[ORM\Index(name: 'coupon_made_by', columns: ['made_by'])]
class Coupon
{
    public const int MAX_CODE_LENGTH = 40;

    /** customerRefusal(): the customer used it as often as each may. */
    public const string USED_BY_CUSTOMER = 'used_by_customer';

    /** customerRefusal(): it is for a first order, and this is not the customer's first. */
    public const string NOT_FIRST_ORDER = 'not_first_order';

    /** customerRefusal(): it is for customer groups, and the customer is in none of them, or not logged in. */
    public const string NOT_IN_GROUP = 'not_in_group';

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::MAX_CODE_LENGTH)]
    private string $code;

    #[ORM\Column(length: 255)]
    private string $description;

    #[ORM\Column(length: 20, enumType: CouponKind::class)]
    private CouponKind $kind;

    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS)]
    private string $amount;

    /** The most a percentage takes off the order. */
    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS, nullable: true)]
    private ?string $cap;

    #[ORM\Column]
    private bool $active;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startsAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $endsAt;

    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS, nullable: true)]
    private ?string $minSubtotal;

    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS, nullable: true)]
    private ?string $maxSubtotal;

    /** How many matching items the order needs. */
    #[ORM\Column]
    private int $minQuantity;

    /** @var list<string> ISO 3166-1 alpha-2; none: everywhere */
    #[ORM\Column(type: 'json')]
    private array $countries;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $productIds;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $categoryIds;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $brandIds;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $excludedProductIds;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $excludedCategoryIds;

    #[ORM\Column]
    private bool $excludeSaleItems;

    /** It comes off prices whose price rule keeps coupons out. */
    #[ORM\Column(options: ['default' => false])]
    private bool $overridesPriceRules = false;

    /** Free shipping on every way to ship; otherwise on the cheapest one offered. */
    #[ORM\Column(options: ['default' => false])]
    private bool $freeShippingEveryRate = false;

    /** A free gift or buy-get: the shop adds the items given to the cart (missingGift()); otherwise the shopper does. */
    #[ORM\Column(options: ['default' => true])]
    private bool $addsItems = true;

    #[ORM\Column]
    private bool $combines;

    #[ORM\Column(nullable: true)]
    private ?int $usageLimit;

    #[ORM\Column(nullable: true)]
    private ?int $perCustomerLimit;

    #[ORM\Column]
    private bool $firstOrderOnly;

    /** @var list<int> the customer groups it is kept for; none: everyone */
    #[ORM\Column(type: 'json')]
    private array $groupIds;

    /** Orders that use it, not cancelled or failed. */
    #[ORM\Column]
    private int $uses = 0;

    /** Buy-get: how many to buy, and how many it gives off, each time; a free gift: how many of it. */
    #[ORM\Column(options: ['default' => 0])]
    private int $buyQuantity = 0;

    #[ORM\Column(options: ['default' => 0])]
    private int $getQuantity = 0;

    /** @var list<int> buy-get: the items it gives off; none of these or the categories: the matching items */
    #[ORM\Column(type: 'json')]
    private array $getProductIds = [];

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $getCategoryIds = [];

    #[ORM\Column(nullable: true)]
    private ?int $giftProductId = null;

    /** It applies by itself; its code is the shop's own and is never entered. */
    #[ORM\Column(options: ['default' => false])]
    private bool $automatic;

    /** The promotion blocks tell shoppers of it, a code with the code to enter. */
    #[ORM\Column(options: ['default' => false])]
    private bool $advertised;

    /** The add-on that made it, which may take it back; null for the shop's own. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $madeBy;

    /**
     * @param bool|null $advertised null for the default: an automatic discount is shown to shoppers, a code is not
     */
    public function __construct(CouponTerms $terms, bool $automatic = false, ?bool $advertised = null, ?string $madeBy = null)
    {
        $this->madeBy = $madeBy;
        $this->automatic = $automatic;
        $this->advertised = $advertised ?? $automatic;
        $this->change($terms);
        if ($automatic && $this->description === '') {
            throw new CouponRuleViolation('An automatic discount has a description: customers see it instead of a code.', 'orillacart_invalid_coupon_description');
        }
    }

    public function isAutomatic(): bool
    {
        return $this->automatic;
    }

    public function madeBy(): ?string
    {
        return $this->madeBy;
    }

    public function isAdvertised(): bool
    {
        return $this->advertised;
    }

    /** Whether the promotion blocks tell shoppers of it; null for the default (shown when automatic). */
    public function advertise(?bool $advertised): void
    {
        $this->advertised = $advertised ?? $this->automatic;
    }

    public static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }

    /** Whether a text, normalized, can be a coupon's code. */
    public static function isCode(string $code): bool
    {
        return mb_strlen($code) <= self::MAX_CODE_LENGTH && preg_match('/^[\p{L}\p{N}_-]+\z/u', $code) === 1;
    }

    /**
     * @throws CouponRuleViolation for terms that do not make a coupon
     */
    public function change(CouponTerms $terms): void
    {
        $code = self::normalize($terms->code);
        if (!self::isCode($code)) {
            throw new CouponRuleViolation('A code has up to %d letters, digits, dashes and underscores.', 'orillacart_invalid_coupon_code', values: [self::MAX_CODE_LENGTH]);
        }
        if ($terms->kind === CouponKind::Percent && (!$terms->amount->isPercentOff() || $terms->amount->isZero())) {
            throw new CouponRuleViolation('A percentage is more than 0 and at most 100.', 'orillacart_invalid_coupon_amount');
        }
        if ($terms->kind === CouponKind::BuyGet && (!$terms->amount->isPercentOff() || $terms->amount->isZero())) {
            throw new CouponRuleViolation('The items given are discounted by more than 0 and at most 100%.', 'orillacart_invalid_coupon_amount');
        }
        if ($terms->kind === CouponKind::BuyGet && ($terms->buyQuantity < 1 || $terms->getQuantity < 1)) {
            throw new CouponRuleViolation('Say how many items to buy and how many it gives, at least 1 each.', 'orillacart_invalid_coupon_quantities');
        }
        if ($terms->kind === CouponKind::FreeGift && ($terms->giftProductId === null || $terms->giftProductId < 1 || $terms->getQuantity < 1)) {
            throw new CouponRuleViolation('A free gift names the product given, and at least 1 of it.', 'orillacart_invalid_coupon_gift');
        }
        if (!\in_array($terms->kind, [CouponKind::FreeShipping, CouponKind::FreeGift], true) && ($terms->amount->isZero() || $terms->amount->isNegative())) {
            throw new CouponRuleViolation('A coupon takes off more than nothing.', 'orillacart_invalid_coupon_amount');
        }
        if ($terms->startsAt !== null && $terms->endsAt !== null && $terms->endsAt <= $terms->startsAt) {
            throw new CouponRuleViolation('A coupon ends after it starts.', 'orillacart_invalid_coupon_dates');
        }
        if ($terms->minSubtotal !== null && $terms->maxSubtotal !== null && $terms->maxSubtotal->compare($terms->minSubtotal) < 0) {
            throw new CouponRuleViolation('The largest order is no smaller than the smallest.', 'orillacart_invalid_coupon_subtotal');
        }
        if ($terms->usageLimit !== null && $terms->usageLimit < 1 || $terms->perCustomerLimit !== null && $terms->perCustomerLimit < 1 || $terms->minQuantity < 0) {
            throw new CouponRuleViolation('Limits are at least 1.', 'orillacart_invalid_coupon_limit');
        }
        $this->code = $code;
        $this->description = mb_substr(trim($terms->description), 0, 255);
        $this->kind = $terms->kind;
        $this->amount = (\in_array($terms->kind, [CouponKind::FreeShipping, CouponKind::FreeGift], true) ? Money::zero() : $terms->amount)->toFixed();
        $this->cap = \in_array($terms->kind, [CouponKind::Percent, CouponKind::BuyGet], true) ? $terms->cap?->toFixed() : null;
        $this->active = $terms->active;
        $this->startsAt = $terms->startsAt;
        $this->endsAt = $terms->endsAt;
        $this->minSubtotal = $terms->minSubtotal?->toFixed();
        $this->maxSubtotal = $terms->maxSubtotal?->toFixed();
        $this->minQuantity = $terms->minQuantity;
        $this->countries = array_values(array_unique(array_map(strtoupper(...), $terms->countries)));
        $this->productIds = self::ids($terms->productIds);
        $this->categoryIds = self::ids($terms->categoryIds);
        $this->brandIds = self::ids($terms->brandIds);
        $this->excludedProductIds = self::ids($terms->excludedProductIds);
        $this->excludedCategoryIds = self::ids($terms->excludedCategoryIds);
        $this->excludeSaleItems = $terms->excludeSaleItems;
        $this->overridesPriceRules = $terms->overridesPriceRules;
        $this->freeShippingEveryRate = $terms->freeShippingEveryRate;
        $this->addsItems = $terms->addsItems;
        $this->combines = $terms->combines;
        $this->usageLimit = $terms->usageLimit;
        $this->perCustomerLimit = $terms->perCustomerLimit;
        $this->firstOrderOnly = $terms->firstOrderOnly;
        $this->groupIds = self::ids($terms->groupIds);
        $buyGet = $terms->kind === CouponKind::BuyGet;
        $this->buyQuantity = $buyGet ? $terms->buyQuantity : 0;
        $this->getQuantity = $buyGet || $terms->kind === CouponKind::FreeGift ? $terms->getQuantity : 0;
        $this->getProductIds = $buyGet ? self::ids($terms->getProductIds) : [];
        $this->getCategoryIds = $buyGet ? self::ids($terms->getCategoryIds) : [];
        $this->giftProductId = $terms->kind === CouponKind::FreeGift ? $terms->giftProductId : null;
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The coupon has no id until it is saved.');
    }

    public function code(): string
    {
        return $this->code;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function kind(): CouponKind
    {
        return $this->kind;
    }

    public function combines(): bool
    {
        return $this->combines;
    }

    public function uses(): int
    {
        return $this->uses;
    }

    public function terms(): CouponTerms
    {
        return new CouponTerms(
            $this->code,
            $this->kind,
            Money::of($this->amount),
            $this->description,
            $this->cap === null ? null : Money::of($this->cap),
            $this->active,
            $this->startsAt,
            $this->endsAt,
            $this->minSubtotal === null ? null : Money::of($this->minSubtotal),
            $this->maxSubtotal === null ? null : Money::of($this->maxSubtotal),
            $this->minQuantity,
            $this->countries,
            $this->productIds,
            $this->categoryIds,
            $this->brandIds,
            $this->excludedProductIds,
            $this->excludedCategoryIds,
            $this->excludeSaleItems,
            $this->combines,
            $this->usageLimit,
            $this->perCustomerLimit,
            $this->firstOrderOnly,
            $this->buyQuantity,
            $this->getQuantity,
            $this->getProductIds,
            $this->getCategoryIds,
            $this->giftProductId,
            $this->overridesPriceRules,
            $this->freeShippingEveryRate,
            $this->addsItems,
            $this->groupIds,
        );
    }

    /** Whether the shop can offer the code now, as a reminder does: on, begun, not ended or used up, and typed. */
    public function offerable(\DateTimeImmutable $now): bool
    {
        return !$this->automatic
            && $this->active
            && ($this->startsAt === null || $now >= $this->startsAt)
            && ($this->endsAt === null || $now < $this->endsAt)
            && ($this->usageLimit === null || $this->uses < $this->usageLimit);
    }

    /**
     * Why it does not hold for this customer, by who they are: they used it as often as each customer may
     * (USED_BY_CUSTOMER), it is for a first order and this is not theirs (NOT_FIRST_ORDER), or it is for customer groups
     * and they are in none of them (NOT_IN_GROUP); null when it may. The one
     * owner of every rule about who the customer is: checkout (unavailable()), counting the uses as the order is saved,
     * paying a failed order again and opening a closed one paid late all ask it, each in its own words.
     *
     * @param int  $customerUses how often this customer used it on orders that stand
     * @param bool $firstOrder   whether the order is the customer's first
     * @param list<int> $groupIds the customer groups they are in; none for a guest
     *
     * @return self::USED_BY_CUSTOMER|self::NOT_FIRST_ORDER|self::NOT_IN_GROUP|null
     */
    public function customerRefusal(int $customerUses, bool $firstOrder, array $groupIds): ?string
    {
        return match (true) {
            $this->perCustomerLimit !== null && $customerUses >= $this->perCustomerLimit => self::USED_BY_CUSTOMER,
            $this->firstOrderOnly && !$firstOrder => self::NOT_FIRST_ORDER,
            $this->groupIds !== [] && array_intersect($this->groupIds, $groupIds) === [] => self::NOT_IN_GROUP,
            default => null,
        };
    }

    /** Whether it holds only for some customers, by their groups or what they ordered or used before: it waits to know who. */
    public function dependsOnWho(): bool
    {
        return $this->firstOrderOnly || $this->perCustomerLimit !== null || $this->groupIds !== [];
    }

    /**
     * Why the coupon does not hold for the basket, in words for the customer; null when it does.
     *
     * @param int $customerUses how often this customer used it on orders that stand, the order priced again included
     * @param int $ownUses      the uses of the order priced again, which it gives back when it is: not counted
     */
    public function refusal(Basket $basket, \DateTimeImmutable $now, int $customerUses, int $ownUses = 0): ?Text
    {
        return $this->unavailable($basket, $now, $customerUses, $ownUses) ?? $this->unmet($basket);
    }

    /**
     * Whether the shopper could still have it, whatever the cart holds: on, begun, not ended or used up, theirs to
     * use (a first order, uses left, their group) and for their country, when known. The promotion blocks show no other.
     *
     * @param int $customerUses how often this customer used it on orders that stand
     */
    public function obtainable(Basket $basket, \DateTimeImmutable $now, int $customerUses): bool
    {
        return $this->unavailable($basket, $now, $customerUses) === null;
    }

    /**
     * How far the basket is from what the coupon needs of it, measured as refusal() measures: the order's size
     * before any discount (a free gift's own lines left out), the matching items, and the items buy-get gives.
     * Null when no cart could reach it by adding items: the order is past its largest size.
     */
    public function progress(Basket $basket): ?CouponProgress
    {
        [$subtotal, , $units] = $this->measured($basket);
        if ($this->maxSubtotal !== null && $subtotal->compare($basket->inCurrency(Money::of($this->maxSubtotal))) > 0) {
            return null;
        }
        $buyGet = $this->kind === CouponKind::BuyGet;
        // Those the shop adds itself are not the shopper's to add.
        $adds = $this->addsGiven($basket);

        return new CouponProgress(
            $subtotal,
            $this->minSubtotal === null ? null : $basket->inCurrency(Money::of($this->minSubtotal)),
            $units,
            // Buy-get giving off the items it applies to needs those given too.
            max(1, $this->minQuantity, $this->buyQuantity + ($buyGet && !$this->givesOthers() && !$adds ? $this->getQuantity : 0)),
            $buyGet && $this->givesOthers() && !$adds && $this->giftable($basket) === [],
        );
    }

    /**
     * Whether the coupon applies to the item, as it would in a cart: one it is for and does not leave out (nor a
     * free gift's own product).
     */
    public function appliesTo(BasketLine $line): bool
    {
        return $this->matching(new Basket([$line], '', '1')) !== [];
    }

    /**
     * Why it cannot hold for this shopper now, whatever the cart (refusal() without the cart's size); null when it
     * may.
     *
     * @param int $customerUses how often this customer used it on orders that stand
     * @param int $ownUses      of them, the uses of the order priced again: not counted
     */
    public function unavailable(Basket $basket, \DateTimeImmutable $now, int $customerUses, int $ownUses = 0): ?Text
    {
        return match (true) {
            !$this->active => new Text('This code is not valid.'),
            $this->startsAt !== null && $now < $this->startsAt => new Text('This code is not valid yet.'),
            $this->endsAt !== null && $now >= $this->endsAt => new Text('This code has expired.'),
            $this->usageLimit !== null && $this->uses - $ownUses >= $this->usageLimit => new Text('This code has been used up.'),
            ($customer = $this->customerRefusal(max(0, $customerUses - $ownUses), $basket->firstOrder, $basket->groupIds)) !== null => match ($customer) {
                self::USED_BY_CUSTOMER => new Text('You have already used this code.'),
                self::NOT_FIRST_ORDER => new Text('This code is for a first order only.'),
                self::NOT_IN_GROUP => $basket->customerId === null ? new Text('This code is for certain customers only. Log in to use it if you are one of them.') : new Text('This code is for certain customers only.'),
            },
            $this->countries !== [] && $basket->country !== null && !\in_array($basket->country, $this->countries, true) => new Text('This code is not valid for your country.'),
            default => null,
        };
    }

    /** What the cart lacks for it: its size, the items it applies to, those buy-get gives; null for nothing. */
    private function unmet(Basket $basket): ?Text
    {
        [$subtotal, $matching, $units] = $this->measured($basket);
        $adds = $this->addsGiven($basket);

        return match (true) {
            $this->minSubtotal !== null && $subtotal->compare($basket->inCurrency(Money::of($this->minSubtotal))) < 0 => Text::of('This code needs an order of at least %1$s %2$s.', $basket->inCurrency(Money::of($this->minSubtotal))->rounded(new Currency($basket->currency)->decimals()), $basket->currency),
            $this->maxSubtotal !== null && $subtotal->compare($basket->inCurrency(Money::of($this->maxSubtotal))) > 0 => Text::of('This code is for orders of up to %1$s %2$s.', $basket->inCurrency(Money::of($this->maxSubtotal))->rounded(new Currency($basket->currency)->decimals()), $basket->currency),
            $matching === [] => new Text('This code does not apply to the items in your cart.'),
            $units < max(1, $this->minQuantity, $this->buyQuantity) => Text::of('This code needs at least %d of the items it applies to.', max($this->minQuantity, $this->buyQuantity)),
            $this->kind === CouponKind::BuyGet && !$this->givesOthers() && !$adds && $units < $this->buyQuantity + $this->getQuantity => Text::of('This code needs %1$d of the items it applies to: %2$d to buy and %3$d it gives.', $this->buyQuantity + $this->getQuantity, $this->buyQuantity, $this->getQuantity),
            $this->kind === CouponKind::BuyGet && $this->givesOthers() && !$adds && $this->giftable($basket) === [] => new Text('Add the items this code gives off to your cart.'),
            default => null,
        };
    }

    /**
     * What the rules on the cart's size judge: its items before any discount (a free gift's own lines do not count
     * towards the order they are given with), the matching lines, and how many items those hold.
     *
     * @return array{Money, array<int, BasketLine>, int}
     */
    private function measured(Basket $basket): array
    {
        $subtotal = $basket->subtotal();
        $matching = $this->matching($basket);
        if ($this->kind === CouponKind::FreeGift) {
            foreach ($this->giftLines($basket) as $line) {
                if ($line->sized) {
                    $subtotal = $subtotal->subtract($line->total);
                }
            }
        }

        return [$subtotal, $matching, array_sum(array_map(static fn(BasketLine $line): int => $line->quantity, $matching))];
    }

    /**
     * What it takes off each line, by the line's index in the basket: never more than the line costs. A free
     * shipping coupon takes nothing off the items.
     *
     * @return array<int, Money>
     */
    public function discounts(Basket $basket): array
    {
        $matching = $this->matching($basket);
        // A percentage is the same in any currency; an amount is the shop's.
        $amount = \in_array($this->kind, [CouponKind::OrderAmount, CouponKind::ItemAmount], true) ? $basket->inCurrency(Money::of($this->amount)) : Money::of($this->amount);
        $discounts = [];
        switch ($this->kind) {
            case CouponKind::FreeShipping:
                return [];
            case CouponKind::FreeGift:
                $left = $this->getQuantity;
                foreach ($this->giftLines($basket) as $index => $line) {
                    $given = min($left, $line->quantity);
                    $discounts[$index] = self::atMost($line->total->proportion(Money::of((string) $given), Money::of((string) $line->quantity)), $line->total);
                    $left -= $given;
                }

                return array_filter($discounts, static fn(Money $discount): bool => !$discount->isZero());
            case CouponKind::BuyGet:
                $discounts = $this->buyGet($basket);
                $cap = $this->cap === null ? null : $basket->inCurrency(Money::of($this->cap));

                return $cap === null || $discounts === [] ? $discounts : self::spread(self::atMost(self::sum($discounts), $cap), $discounts);
            case CouponKind::ItemAmount:
                foreach ($matching as $index => $line) {
                    $discounts[$index] = self::atMost($amount->times($line->quantity), $line->total);
                }

                return $discounts;
            case CouponKind::Percent:
                foreach ($matching as $index => $line) {
                    $discounts[$index] = $line->total->percent($this->amount);
                }
                $cap = $this->cap === null ? null : $basket->inCurrency(Money::of($this->cap));

                return $cap === null ? $discounts : self::spread(self::atMost(self::sum($discounts), $cap), $discounts);
            case CouponKind::OrderAmount:
                $totals = array_map(static fn(BasketLine $line): Money => $line->total, $matching);

                return self::spread(self::atMost($amount, self::sum($totals)), $totals);
        }
    }

    public function freeShipping(): bool
    {
        return $this->kind === CouponKind::FreeShipping;
    }

    /** Its free shipping covers every way to ship, not only the cheapest. */
    public function freeShippingEveryRate(): bool
    {
        return $this->freeShipping() && $this->freeShippingEveryRate;
    }

    /**
     * What the order still needs to have added, besides what is in it already: a free gift, or the items buy-get
     * gives free when the shop can tell which (addsGiven()). Of buy 2 get 1 free, 2 lamps get a third, 3 nothing
     * more (the third is the free one), 5 a sixth; buying 2 of others, the one product it names.
     *
     * @return array{productId: int, quantity: int}|null the product and how many
     */
    public function missingGift(Basket $basket): ?array
    {
        if ($this->kind === CouponKind::BuyGet) {
            return $this->missingGiven($basket);
        }
        if ($this->kind !== CouponKind::FreeGift || $this->giftProductId === null || !$this->addsItems) {
            return null;
        }
        $have = array_sum(array_map(static fn(BasketLine $line): int => $line->quantity, $this->giftLines($basket)));

        return $have >= $this->getQuantity ? null : ['productId' => $this->giftProductId, 'quantity' => $this->getQuantity - $have];
    }

    /**
     * How many items it gives for what is kept of an order, its items given left out: a free gift's, while the
     * order still meets it; buy-get's, a round for each it buys. For what becomes of an item given when items it
     * came with go back.
     */
    public function earns(Basket $kept): int
    {
        if ($this->kind === CouponKind::FreeGift) {
            return $this->unmet($kept) === null ? $this->getQuantity : 0;
        }
        if ($this->kind !== CouponKind::BuyGet || $this->buyQuantity < 1) {
            return 0;
        }
        [$subtotal, $matching] = $this->measured($kept);
        if ($this->minSubtotal !== null && $subtotal->compare($kept->inCurrency(Money::of($this->minSubtotal))) < 0) {
            return 0;
        }
        // What it gives of its own named items is not bought for it.
        $bought = array_sum(array_map(fn(BasketLine $line): int => $this->givesOthers() && $this->giftable(new Basket([$line], '', '1')) !== [] ? 0 : $line->quantity, $matching));

        return intdiv($bought, $this->buyQuantity) * $this->getQuantity;
    }

    /**
     * Whether what is kept of an order still meets what the coupon needs of the order's size (its least order,
     * how many items it applies to), for what it took off going back when items it came with go back. True for a
     * coupon that gives items, whose items given the return policy judges (earns()).
     */
    public function stillMet(Basket $kept): bool
    {
        if ($this->kind === CouponKind::FreeGift || $this->kind === CouponKind::BuyGet) {
            return true;
        }
        [$subtotal, , $units] = $this->measured($kept);

        return ($this->minSubtotal === null || $subtotal->compare($kept->inCurrency(Money::of($this->minSubtotal))) >= 0)
            && ($units === 0 || $units >= max(1, $this->minQuantity));
    }

    /**
     * Whether what it takes off is items made free: a free gift, or buy-get giving its items at no price and
     * without a cap. Whoever put them in the cart, they are items it gave (Returns' policy for free items).
     */
    public function makesItemsFree(): bool
    {
        return $this->kind === CouponKind::FreeGift
            || ($this->kind === CouponKind::BuyGet && $this->cap === null && Money::of($this->amount)->compare(Money::of('100')) >= 0);
    }

    /**
     * Whether it could give items for the cart to hold (missingGift()), whatever the cart: a free gift, or buy-get
     * giving its items free, uncapped, of a product the shop can tell.
     */
    public function givesItems(): bool
    {
        return match ($this->kind) {
            CouponKind::FreeGift => $this->giftProductId !== null && $this->addsItems,
            CouponKind::BuyGet => $this->addsGiven(new Basket([], '', '1')),
            default => false,
        };
    }

    /**
     * @return array{productId: int, quantity: int}|null
     */
    private function missingGiven(Basket $basket): ?array
    {
        if (!$this->addsGiven($basket)) {
            return null;
        }
        $matching = $this->matching($basket);
        if (!$this->givesOthers()) {
            $product = array_first($matching)?->productId;
            $round = $this->buyQuantity + $this->getQuantity;
            $left = array_sum(array_map(static fn(BasketLine $line): int => $line->quantity, $matching)) % $round;

            return $product === null || $left < $this->buyQuantity ? null : ['productId' => $product, 'quantity' => $round - $left];
        }
        $product = $this->getProductIds[0];
        $bought = array_sum(array_map(static fn(BasketLine $line): int => $line->productId === $product ? 0 : $line->quantity, $matching));
        $given = array_sum(array_map(static fn(BasketLine $line): int => $line->quantity, $this->giftable($basket)));
        $missing = intdiv($bought, $this->buyQuantity) * $this->getQuantity - $given;

        return $missing > 0 ? ['productId' => $product, 'quantity' => $missing] : null;
    }

    /**
     * Buy-get giving its items free, without a cap, of a product the shop can tell: the one the items it applies
     * to are all of (none in the cart yet counts), or the one product it names. The shop adds those it gives, so
     * the cart needs only those to buy. Given at a price, they are the shopper's to choose, as when the shop says
     * the shopper adds them.
     */
    private function addsGiven(Basket $basket): bool
    {
        if ($this->kind !== CouponKind::BuyGet || !$this->addsItems || $this->cap !== null || Money::of($this->amount)->compare(Money::of('100')) < 0) {
            return false;
        }
        if ($this->givesOthers()) {
            return $this->getCategoryIds === [] && \count($this->getProductIds) === 1;
        }

        return \count(array_unique(array_map(static fn(BasketLine $line): int => $line->productId, $this->matching($basket)))) <= 1;
    }

    /**
     * What buy-get takes off, by line: each round, the dearest matching items not yet counted are bought and the
     * cheapest items it gives that are left are given, until there are not enough for another round.
     *
     * @return array<int, Money>
     */
    private function buyGet(Basket $basket): array
    {
        $discounts = [];
        foreach ($this->unitsGiven($basket) as $index => $count) {
            $line = $basket->lines[$index];
            $discounts[$index] = self::atMost(self::unitPrice($line)->percent($this->amount)->times($count), $line->total);
        }
        ksort($discounts);

        return $discounts;
    }

    /**
     * How many whole items of each line it makes free, where that is what it does (makesItemsFree()): the order
     * writes them as given by it.
     *
     * @return array<int, int> by the line's index
     */
    public function freeUnits(Basket $basket): array
    {
        if (!$this->makesItemsFree()) {
            return [];
        }
        $units = [];
        if ($this->kind === CouponKind::FreeGift) {
            $left = $this->getQuantity;
            foreach ($this->giftLines($basket) as $index => $line) {
                $units[$index] = min($left, $line->quantity);
                $left -= $units[$index];
            }
        } else {
            $units = $this->unitsGiven($basket);
        }

        return array_filter($units, static fn(int $count): bool => $count > 0);
    }

    /**
     * How many items of each line buy-get gives. Counted by line, never item by item: the rounds that take the same
     * from the same lines are counted at once, so the work grows with the lines and not with how many are ordered.
     *
     * @return array<int, int> by the line's index
     */
    private function unitsGiven(Basket $basket): array
    {
        $buyable = $this->matching($basket);
        $giftable = $this->givesOthers() ? $this->giftable($basket) : $buyable;
        $left = array_map(static fn(BasketLine $line): int => $line->quantity, $buyable + $giftable);
        $price = array_map(static fn(BasketLine $line): int => self::unitPrice($line)->tenThousandths, $buyable + $giftable);
        // The items written as given by it are the ones it gives, before any other, and the last it counts as
        // bought: an order's lines say which items were free, and a return is judged by them.
        $own = array_map(fn(BasketLine $line): int => $line->givenBy === $this->code ? 1 : 0, $buyable + $giftable);
        $dearest = array_keys($buyable);
        usort($dearest, static fn(int $a, int $b): int => [$own[$a], $price[$b], $a] <=> [$own[$b], $price[$a], $b]);
        $cheapest = array_keys($giftable);
        usort($cheapest, static fn(int $a, int $b): int => [$own[$b], $price[$a], $a] <=> [$own[$a], $price[$b], $b]);
        $all = [];
        while (true) {
            $bought = self::pick($dearest, $this->buyQuantity, $left);
            $given = $bought === null ? null : self::pick($cheapest, $this->getQuantity, self::without($left, $bought));
            if ($bought === null || $given === null) {
                break;
            }
            // The same round again for as long as each of its lines has what it takes: one that takes the last of a
            // line comes once.
            $rounds = \PHP_INT_MAX;
            foreach (array_keys($bought + $given) as $line) {
                $rounds = min($rounds, intdiv($left[$line], ($bought[$line] ?? 0) + ($given[$line] ?? 0)));
            }
            $left = self::without(self::without($left, $bought, $rounds), $given, $rounds);
            foreach ($given as $line => $count) {
                $all[$line] = ($all[$line] ?? 0) + $count * $rounds;
            }
        }

        return $all;
    }

    /**
     * @param list<int> $lines the lines' indexes, in the order to take from them
     * @param array<int, int> $left how many items each still has
     *
     * @return array<int, int>|null how many it takes of each line for $count in all, or null when there are not enough
     */
    private static function pick(array $lines, int $count, array $left): ?array
    {
        $picked = [];
        foreach ($lines as $line) {
            $taken = min($count, $left[$line] ?? 0);
            if ($taken > 0) {
                $picked[$line] = $taken;
                $count -= $taken;
            }
        }

        return $count === 0 ? $picked : null;
    }

    /**
     * @param array<int, int> $left
     * @param array<int, int> $taken
     *
     * @return array<int, int>
     */
    private static function without(array $left, array $taken, int $times = 1): array
    {
        foreach ($taken as $line => $count) {
            $left[$line] = ($left[$line] ?? 0) - $count * $times;
        }

        return $left;
    }

    /** One item's share of what its line costs now. */
    private static function unitPrice(BasketLine $line): Money
    {
        return $line->total->proportion(Money::of('1'), Money::of((string) $line->quantity));
    }

    /** Buy-get names the items it gives, rather than giving off those it applies to. */
    private function givesOthers(): bool
    {
        return $this->getProductIds !== [] || $this->getCategoryIds !== [];
    }

    /**
     * The lines buy-get gives off when it names its own: left out of no coupon (excluded products and categories,
     * sale items when it leaves them, prices a price rule keeps coupons off), not free already, and not made
     * dearer by what the shopper chose for them.
     *
     * @return array<int, BasketLine>
     */
    private function giftable(Basket $basket): array
    {
        $giftable = [];
        foreach ($basket->lines as $index => $line) {
            $named = \in_array($line->productId, $this->getProductIds, true) || array_intersect($line->categoryIds, $this->getCategoryIds) !== [];
            if ($named && $line->plain && !$this->excludes($line) && !$this->givenByAnother($line) && !$line->total->isZero()) {
                $giftable[$index] = $line;
            }
        }

        return $giftable;
    }

    /**
     * The lines of a free gift's product, by their index; the gift is given off those written as given by it first,
     * then off the last. The product as the shop gives it: one the shopper made dearer (an option at a price, a paid
     * personalisation) is theirs to pay.
     *
     * @return array<int, BasketLine>
     */
    private function giftLines(Basket $basket): array
    {
        $lines = array_filter($basket->lines, fn(BasketLine $line): bool => $this->giftProductId !== null && $line->productId === $this->giftProductId && $line->plain && !$this->givenByAnother($line) && !$line->total->isZero());

        $lines = array_reverse($lines, true);

        return array_filter($lines, fn(BasketLine $line): bool => $line->givenBy === $this->code) + $lines;
    }

    /** An order uses it. */
    public function use(): void
    {
        ++$this->uses;
    }

    /** An order that used it was cancelled or failed. */
    public function release(): void
    {
        $this->uses = max(0, $this->uses - 1);
    }

    /**
     * Whether another coupon gave the line: it is that coupon's, so this one neither counts it towards its least
     * items, takes money off it, nor gives it. Counted, a free keychain would make one lamp "two or more", and the
     * money taken off it would leave its own coupon nothing to give.
     */
    private function givenByAnother(BasketLine $line): bool
    {
        return $line->givenBy !== null && $line->givenBy !== $this->code;
    }

    /** Whether the coupon leaves the line out, whatever it applies to. */
    private function excludes(BasketLine $line): bool
    {
        return \in_array($line->productId, $this->excludedProductIds, true)
            || array_intersect($line->categoryIds, $this->excludedCategoryIds) !== []
            || ($this->excludeSaleItems && $line->onSale)
            || (!$line->coupons && !$this->overridesPriceRules);
    }

    /**
     * The lines the coupon applies to, by their index.
     *
     * @return array<int, BasketLine>
     */
    private function matching(Basket $basket): array
    {
        $matching = [];
        foreach ($basket->lines as $index => $line) {
            $targeted = $this->productIds === [] && $this->categoryIds === [] && $this->brandIds === []
                || \in_array($line->productId, $this->productIds, true)
                || array_intersect($line->categoryIds, $this->categoryIds) !== []
                || array_intersect($line->brandIds, $this->brandIds) !== [];
            $excluded = $this->excludes($line);
            $gift = $this->kind === CouponKind::FreeGift && $line->productId === $this->giftProductId;
            if ($targeted && !$excluded && !$gift && !$this->givenByAnother($line) && !$line->total->isZero()) {
                $matching[$index] = $line;
            }
        }

        return $matching;
    }

    /**
     * Splits an amount over the lines in proportion to their weights; the largest line takes the rounding, as
     * it has the most room for it.
     *
     * @param array<int, Money> $weights
     *
     * @return array<int, Money>
     */
    private static function spread(Money $amount, array $weights): array
    {
        $whole = self::sum($weights);
        $largest = array_key_first($weights);
        if ($whole->isZero() || $largest === null) {
            return [];
        }
        foreach ($weights as $index => $weight) {
            if ($weight->compare($weights[$largest]) > 0) {
                $largest = $index;
            }
        }
        $shares = [];
        $left = $amount;
        foreach ($weights as $index => $weight) {
            if ($index !== $largest) {
                $shares[$index] = self::atMost($amount->proportion($weight, $whole), $weight);
                $left = $left->subtract($shares[$index]);
            }
        }
        $shares[$largest] = self::atMost($left, $weights[$largest]);
        ksort($shares);

        return $shares;
    }

    /**
     * @param array<int, Money> $amounts
     */
    private static function sum(array $amounts): Money
    {
        return array_reduce($amounts, static fn(Money $sum, Money $amount): Money => $sum->add($amount), Money::zero());
    }

    private static function atMost(Money $amount, Money $limit): Money
    {
        return $amount->compare($limit) > 0 ? $limit : $amount;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function ids(array $ids): array
    {
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }
}
