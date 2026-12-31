<?php

declare(strict_types=1);

namespace OrillaCart\Exchange\Application\Dto;

use OrillaCart\Catalog\Application\Dto\SaveSale;

/**
 * A row of a products file read whole, every cell checked, before anything is written (ProductRows::read()).
 *
 * @phpstan-type ProductChanges array{price?: string, type?: string, sale?: ?SaveSale, sku?: ?string, taxable?: bool, stockMode?: string, purchasable?: bool, featured?: bool, weight?: ?string, length?: ?string, width?: ?string, height?: ?string, backorders?: string, backorderLimit?: ?int, lowStockThreshold?: ?int, taxCode?: ?string, makerId?: ?int, responsibleId?: ?int, safetyExemption?: ?string, customsCode?: ?string, originCountry?: ?string, customsDescription?: ?string, noBarcode?: bool}
 * @phpstan-type VariationChanges array{price?: string, sale?: ?SaveSale, sku?: ?string, stockMode?: string, weight?: ?string, length?: ?string, width?: ?string, height?: ?string, backorders?: ?string, backorderLimit?: ?int, lowStockThreshold?: ?int, barcode?: ?string, partNumber?: ?string}
 */
final readonly class ReadRow
{
    /**
     * @param array<string, string>                                                        $cells       the row's cells, as read
     * @param int|null                                                                     $productId   null for a new product
     * @param ProductChanges                                                               $changes     what SaveProduct changes of a product's row
     * @param VariationChanges                                                             $variation   what SaveVariation changes of a variation's row
     * @param array<int, array{?int, ?int}>                                                $levels      by stockroom: the level wanted, and the one read; a new product's are read once it counts stock
     * @param array{categories: ?list<string>, brands: ?list<string>, tags: ?list<string>} $lists
     */
    public function __construct(
        public array $cells,
        public ?int $productId,
        public ?int $variationId,
        public ?string $status,
        public array $changes,
        public array $variation,
        public array $levels,
        public array $lists,
    ) {}
}
