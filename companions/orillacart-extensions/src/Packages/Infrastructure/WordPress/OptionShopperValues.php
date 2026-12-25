<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\ShopperValues;
use OrillaCartExtensions\Packages\Application\ShopperValuesSetting;

/** The choice in an option, read with the rest of the site's options; until the owner chooses, the visitor is asked. */
final readonly class OptionShopperValues implements ShopperValuesSetting
{
    public const string OPTION = 'orillacart_extension_shopper_values';

    public function get(): ShopperValues
    {
        $kept = get_option(self::OPTION);

        return ShopperValues::tryFrom(\is_string($kept) ? $kept : '') ?? ShopperValues::Agreed;
    }

    public function set(ShopperValues $choice): void
    {
        update_option(self::OPTION, $choice->value, true);
    }
}
