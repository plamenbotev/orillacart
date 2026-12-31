<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

use OrillaCart\Shared\Domain\Money;

/**
 * What an order's items came to as the shop priced them again (Order::replaceItems()): the total, whether the prices
 * include tax, the exemption and the tax service they went by, and the import scheme its goods came under.
 */
final readonly class ItemsPriced
{
    /**
     * @param array{reason: string, certificate: string}|null $taxExemption the exemption the new prices went by
     */
    public function __construct(
        public Money $total,
        public bool $pricesIncludeTax,
        public ?array $taxExemption = null,
        /** The tax service that worked them out; null for the shop's own rates. */
        public ?string $taxProvider = null,
        /** The import scheme its goods came under ("ioss"), and the shop's number there when it charges the tax. */
        public ?string $importScheme = null,
        public ?string $importNumber = null,
        /** Its goods cross a customs border and no scheme took the tax: import VAT and duties may be due on delivery. */
        public bool $importCharges = false,
    ) {}
}
