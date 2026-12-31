<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

/**
 * Command: change many products at once, as the products list's bulk edit does. Each change is left out with
 * null.
 *
 * @param string|null $price set (to the amount), raise or lower (by it), raise_percent or lower_percent (by it)
 * @param string|null $sale  set (to the amount), percent_off (the price less it), or remove
 * @param int|null    $makerId         who made them; 0 for the maker of each one's brand or category
 * @param string|null $safetyExemption why the EU's product safety rules do not cover them (SafetyExemption); "" when they do
 * @param string|null $customsCode     their customs (HS) code; "" for none
 * @param string|null $originCountry   the country they were made in, as two letters; "" for none
 * @param string|null $stock set (the stockroom's level to the number) or add (it, below zero to take)
 */
final readonly class BulkEdit
{
    public const array PRICES = ['set', 'raise', 'lower', 'raise_percent', 'lower_percent'];
    public const array SALES = ['set', 'percent_off', 'remove'];
    public const array STOCKS = ['set', 'add'];

    public function __construct(
        public ?string $price = null,
        public string $priceBy = '',
        public ?string $sale = null,
        public string $saleBy = '',
        public ?string $stock = null,
        public ?int $stockroomId = null,
        public int $stockBy = 0,
        public ?int $makerId = null,
        public ?string $safetyExemption = null,
        public ?string $customsCode = null,
        public ?string $originCountry = null,
    ) {}
}
