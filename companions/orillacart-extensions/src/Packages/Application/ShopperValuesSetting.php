<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** The owner's choice of what extensions may keep in shoppers' browsers, for the whole shop. */
interface ShopperValuesSetting
{
    public function get(): ShopperValues;

    public function set(ShopperValues $choice): void;
}
