<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Infrastructure\WordPress\AddOnShopperCart;
use OrillaCart\Platform\Twig\ShopExtension;
use PHPUnit\Framework\TestCase;

/** PLAN 1521: every slot of the cart and the checkout, a new one too, can show what is in the cart. */
final class ShopperCartSlotsTest extends TestCase
{
    public function testTheCartIsShownInEverySlotOfTheCartAndTheCheckout(): void
    {
        $slots = array_filter(ShopExtension::SLOTS, static fn(string $slot): bool => str_starts_with($slot, 'cart_') || str_starts_with($slot, 'checkout_'));

        self::assertSame(array_values($slots), AddOnShopperCart::SLOTS);
    }
}
