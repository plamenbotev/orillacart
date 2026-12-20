<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Cart;

use OrillaCart\Cart\Application\CartLinks;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of a cart reminder's link does, the site's and the tests' alike (PLAN 1160): a visitor's link opens
 * the cart page with the cart's token and the coupon, each read back whole; a customer's leads through logging in to
 * the cart page with the coupon alone; and a value not given is not in the link.
 */
abstract class CartLinksContract extends TestCase
{
    /** The queries the link carries the cart's token and the coupon in. */
    protected const string RECOVER = 'orillacart_cart_link';
    protected const string COUPON = 'orillacart_coupon';

    abstract protected function links(): CartLinks;

    public function testAVisitorsLinkOpensTheCartWithItsTokenAndTheCoupon(): void
    {
        $links = $this->links();
        $url = $links->reminderUrl(ReadLink::AWKWARD, 'SAVE 10%+');

        ReadLink::assertCarries($url, self::RECOVER, ReadLink::AWKWARD);
        ReadLink::assertCarries($url, self::COUPON, 'SAVE 10%+');
        $plain = $links->reminderUrl('abc', null);
        self::assertArrayNotHasKey(self::COUPON, ReadLink::query($plain), 'no coupon given, none in the link');
        self::assertSame(ReadLink::page($url), ReadLink::page($plain), 'the cart page');
    }

    public function testACustomersLinkLeadsThroughLoggingInToTheCartWithTheCoupon(): void
    {
        $links = $this->links();
        $cart = ReadLink::page($links->reminderUrl('abc', null));
        $login = $links->reminderUrl(null, 'SAVE 10%+');

        ReadLink::assertWhole($login);
        $to = ReadLink::query($login)['redirect_to'] ?? null;
        self::assertIsString($to, 'back to the cart after logging in');
        self::assertSame($cart, ReadLink::page($to));
        self::assertSame([self::COUPON => 'SAVE 10%+'], array_diff_key(ReadLink::query($to), ReadLink::query($cart)), 'with the coupon alone');
        self::assertSame($cart, ReadLink::page(ReadLink::value($links->reminderUrl(null, null), 'redirect_to') ?? ''), 'with no coupon either');
    }
}
