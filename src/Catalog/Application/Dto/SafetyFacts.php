<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Domain\SafetyExemption;

/** Who made a product and who answers for it in the EU, where that was said, and what is missing. */
final readonly class SafetyFacts
{
    public const string PRODUCT = 'product';
    public const string BRAND = 'brand';
    public const string CATEGORY = 'category';
    public const string SHOP = 'shop';

    /**
     * @param string|null      $from  where its maker comes from: product, brand, category or shop; null with none
     * @param list<SafetyLack> $lacks nothing for a product that is not sent or that the rules do not cover
     */
    public function __construct(
        public ?Maker $maker,
        public ?Maker $responsible,
        public ?string $from,
        public ?SafetyExemption $exemption = null,
        public array $lacks = [],
    ) {}
}
