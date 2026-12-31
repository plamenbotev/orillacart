<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

use OrillaCart\Shared\Domain\Text;

/** Why the EU's product safety rules do not cover a product: what article 2 of (EU) 2023/988 leaves out. */
enum SafetyExemption: string
{
    case Medicine = 'medicine';
    case Food = 'food';
    case Feed = 'feed';
    case Living = 'living';
    case AnimalByProduct = 'animal_by_product';
    case PlantProtection = 'plant_protection';
    case Aircraft = 'aircraft';
    case Antique = 'antique';

    public function label(): Text
    {
        return match ($this) {
            self::Medicine => Text::of('Medicine'),
            self::Food => Text::of('Food'),
            self::Feed => Text::of('Animal feed'),
            self::Living => Text::of('Living plants and animals'),
            self::AnimalByProduct => Text::of('Animal by-products'),
            self::PlantProtection => Text::of('Plant protection products'),
            self::Aircraft => Text::of('Aircraft'),
            self::Antique => Text::of('Antiques'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn(self $reason): string => $reason->value, self::cases());
    }
}
