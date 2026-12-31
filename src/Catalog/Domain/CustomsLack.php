<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

/** What a product sent across a customs border is asked for and does not say (design 97). */
enum CustomsLack: string
{
    case Code = 'code';
    case Origin = 'origin';
    case Description = 'description';
    case Weight = 'weight';
    /** The maker's number: its part number, or the barcode where the maker uses that. */
    case PartNumber = 'part_number';
    /** The barcode, or that it has none. */
    case Barcode = 'barcode';
}
