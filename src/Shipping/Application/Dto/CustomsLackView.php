<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application\Dto;

use OrillaCart\Catalog\Domain\CustomsLack;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/** Goods of an order that crosses a customs border, and what customs is asked about them that the shop does not say. */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class CustomsLackView
{
    /** @param list<value-of<CustomsLack>> $lacks code, origin, description, weight, part_number, barcode */
    public function __construct(
        public int $productId,
        public string $name,
        public array $lacks,
    ) {}
}
