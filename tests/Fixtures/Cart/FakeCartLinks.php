<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Cart;

use OrillaCart\Cart\Application\CartLinks;

final class FakeCartLinks implements CartLinks
{
    public function reminderUrl(?string $recoverToken, ?string $coupon): string
    {
        $query = http_build_query(array_filter(['orillacart_cart_link' => $recoverToken, 'orillacart_coupon' => $coupon], static fn(?string $value): bool => $value !== null), '', '&', \PHP_QUERY_RFC3986);
        $cart = 'https://shop.test/cart/' . ($query === '' ? '' : '?' . $query);

        return $recoverToken === null ? 'https://shop.test/wp-login.php?redirect_to=' . rawurlencode($cart) : $cart;
    }
}
