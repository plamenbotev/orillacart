<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Storefront;

/**
 * A site block or a product block that takes its place by itself (API 44), beside one of the shop's own: a gift
 * message under the cart's items, a promise over the order button. It stands there on every page the shop lays out,
 * until the owner moves or removes it in the editor, which holds from then on. Implemented beside SiteBlock or
 * ProductBlock.
 *
 *     public function beside(): array { return ['cart-items' => self::AFTER]; }
 */
interface StandsBeside
{
    public const string BEFORE = 'before';
    public const string AFTER = 'after';

    /**
     * The shop's blocks it stands beside, by their names without "orillacart/" ("cart-totals", "checkout-items",
     * "product-price"), each with the side. A name the shop does not have is logged and passed over.
     *
     * @return array<string, self::BEFORE|self::AFTER>
     */
    public function beside(): array;
}
