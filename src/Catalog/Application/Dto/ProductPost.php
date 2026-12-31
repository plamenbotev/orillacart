<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

/**
 * What WordPress keeps of a product: its status, texts, terms, barcode and maker's part number.
 */
final readonly class ProductPost
{
    /** A barcode (GTIN: EAN, UPC or ISBN), or none. */
    public const string BARCODE = '^([0-9]{8}|[0-9]{12,14})?$';
    public const int PART_NUMBER_MOST = 70;

    /**
    * @param string       $status     publish, draft, pending or private
    * @param list<string> $categories each as its path: "Lighting > Desk lamps"
    * @param list<string> $brands
    * @param list<string> $tags
     */
    public function __construct(
        public string $status,
        public string $description,
        public string $shortDescription,
        public array $categories,
        public array $brands,
        public array $tags,
        public string $barcode = '',
        public string $partNumber = '',
        /** The warnings buyers must see, as plain text. */
        public string $warnings = '',
        /** @var list<string> the addresses of its instruction files, PDFs of the media library */
        public array $safetyFiles = [],
    ) {}
}
