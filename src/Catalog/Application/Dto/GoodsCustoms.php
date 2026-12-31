<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\CustomsLack;

/** What customs is told of one product, or of one variation of it (design 97). */
final readonly class GoodsCustoms
{
    /**
     * @param bool              $ships        it is sent; what is not crosses no border
     * @param string|null       $weight       of one, in the shop's weight unit
     * @param string            $sellerNumber its SKU, or its id where it has none
     * @param string|null       $barcode      its own: another size's would be a wrong declaration
     * @param bool              $noBarcode    the shop says that no barcode exists for it
     * @param list<CustomsLack> $lacks
     */
    public function __construct(
        public bool $ships,
        public ?string $code,
        public ?string $originCountry,
        public ?string $description,
        public ?string $weight,
        public string $sellerNumber,
        public ?string $partNumber,
        public ?string $barcode,
        public bool $noBarcode,
        public array $lacks,
    ) {}
}
