<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Tests\Fixtures\Checkout\AskedOutsideTransactions;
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

    /** Whether a code holds is priced with the add-ons, which may ask another server: the cart is not locked meanwhile. */
    public function testACodeIsPricedBeforeTheCartIsLocked(): void
    {
        $this->shop->coupons->create(new SaveCoupon('TEN', 'percent', '10'));
        $addOn = new AskedOutsideTransactions($this->shop->transactions);
        $this->shop->extensions->orderAdjusters[] = $addOn;
        $this->shop->extensions->fees[] = $addOn;
        $cart = $this->cart([10, 1]);

        $this->shop->checkoutCodes->applyCoupon($cart, new CouponCode('ten'));

        self::assertGreaterThan(0, $addOn->asked);
        self::assertSame([], $this->shop->failures->since(0));
        self::assertSame(['TEN'], $this->shop->cartReads->contents($cart)->coupons ?? null);
    }
}
