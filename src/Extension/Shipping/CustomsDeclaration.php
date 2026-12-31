<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Shipping;

/**
 * What customs is told of a parcel that crosses a customs border, with what the shop knows of its goods. Since version 74.
 */
final readonly class CustomsDeclaration
{
    /**
     * @param string|null        $importScheme the scheme the goods come under, as the order keeps it: "ioss", "uk", "voec", "au" or "nz"
     * @param string|null        $importNumber the shop's number there, when the order charged the tax under it. Whoever has
     *                                         it can send parcels in the shop's name: give it to the courier, and keep it nowhere
     * @param string             $currency     of the goods' values
     * @param string             $weightUnit   of the goods' weights: kg, g, lb or oz
     * @param list<CustomsGoods> $goods        a bundle is the products in it
     */
    public function __construct(
        public ?string $importScheme,
        public ?string $importNumber,
        public string $currency,
        public string $weightUnit,
        public array $goods,
    ) {}
}
