<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

/**
 * A price rule as it is to be: what a rule is made from and changed to, whole each time (design 79).
 */
final readonly class PriceRuleDraft
{
    /**
     * @param list<PriceTier> $tiers
     * @param list<int>       $groupIds
     * @param list<int>       $productIds
     * @param list<int>       $categoryIds
     * @param list<int>       $brandIds
     */
    public function __construct(
        public string $name,
        public array $tiers,
        public array $groupIds = [],
        public array $productIds = [],
        public array $categoryIds = [],
        public array $brandIds = [],
        public ?\DateTimeImmutable $startsAt = null,
        public ?\DateTimeImmutable $endsAt = null,
        public bool $withSales = false,
        public bool $active = true,
        public bool $withCoupons = true,
        public bool $combines = false,
    ) {}
}
