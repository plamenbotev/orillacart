<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * Carts nobody touched for as long as the shop keeps them are forgotten.
 */
final class CartRetentionTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Mug');
        $this->shop->products->save(10, new SaveProduct('10'));
    }

    public function testCartsNobodyTouchedForAMonthAreForgotten(): void
    {
        $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $this->shop->clock->modify('+29 days');
        $kept = $this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10));
        $this->shop->clock->modify('+2 days');

        self::assertSame(1, $this->shop->cartRetention->forgetAbandoned());
        self::assertSame(1, $this->shop->cartReads->cart(new CartOwner($kept->newToken))->cart->items);
    }
}
