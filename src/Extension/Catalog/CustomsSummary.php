<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** What customs is told of a product and all its variations. Since version 74. */
final readonly class CustomsSummary
{
    /**
     * @param string|null $code          its tariff (HS) code, 6 to 10 digits
     * @param string|null $originCountry where it was made, as two letters
     * @param string|null $description   what it is, in English
     * @param bool        $noBarcode     the shop says that no barcode exists for it
     */
    public function __construct(
        public ?string $code,
        public ?string $originCountry,
        public ?string $description,
        public bool $noBarcode,
    ) {}
}
