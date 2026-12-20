<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Tests\Fixtures\Checkout\LampShopCheckout;
use PHPUnit\Framework\TestCase;

/**
 * Changing the cart's codes and store credit at checkout.
 */
final class CheckoutCodesTest extends TestCase
{
    use LampShopCheckout;

    public function testChangingTheCartsCodesClaimsIt(): void
    {
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);

        $this->shop->checkoutCodes->useStoreCredit($owner, true);

        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($visitor->token))->cart->items, 'the visitor\'s token opens nothing now');
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items, 'the browser still reaches it, by its customer');
    }

    public function testAChangeToTheCartsCodesIsOneTransaction(): void
    {
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);
        $before = $this->shop->transactions->outermost;

        $this->shop->checkoutCodes->useStoreCredit($owner, true);

        self::assertSame(1, $this->shop->transactions->outermost - $before, 'claimed, read under its lock and changed together');
    }
}
