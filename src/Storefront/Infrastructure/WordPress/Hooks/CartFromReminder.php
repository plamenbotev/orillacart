<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Hooks;

use OrillaCart\Cart\Application\CartCodes;
use OrillaCart\Cart\Application\CartJoins;
use OrillaCart\Cart\Application\CartLinks;
use OrillaCart\Cart\Application\CartRetention;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Shared\Http\SiteCookies;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\AskFirst;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\Shopper;

/**
 * The link in a cart reminder: brings the visitor's cart back to this browser (?orillacart_cart_link=its token),
 * puts the coupon the reminder offered in the cart (?orillacart_coupon=its code), and shows the cart without them.
 * A customer's cart is theirs after logging in, which the link leads through.
 *
 * Opening the link asks first, with a button that posts back to it (AskFirst): the link works once, and a mail
 * scanner or a preview that opens every link must not use it up before its owner does; another site's page must
 * not post the answer for the visitor, nor frame the button. A browser that holds a filled cart keeps
 * it, with the reminded cart's items added (CartJoins::recover()).
 */
#[AsHook('template_redirect', priority: 0)]
final readonly class CartFromReminder implements CartLinks
{
    public const string RECOVER = 'orillacart_cart_link';
    public const string COUPON = 'orillacart_coupon';
    /** The field of the button that confirms bringing the cart back. */
    public const string CONFIRM = 'orillacart_bring_back';

    public function __construct(
        private CartJoins $carts,
        private CartCodes $codes,
        private Shopper $shopper,
        private ShopLinks $links,
        private RateLimiter $limits,
    ) {}

    public function reminderUrl(#[\SensitiveParameter] ?string $recoverToken, ?string $coupon): string
    {
        $cart = $this->links->pages()['cart'] ?? home_url('/');
        $args = array_filter([self::RECOVER => $recoverToken, self::COUPON => $coupon], static fn(?string $value): bool => $value !== null);
        $url = add_query_arg(array_map(rawurlencode(...), $args), $cart);

        return $recoverToken === null ? wp_login_url($url) : $url;
    }

    public function __invoke(): void
    {
        $token = $_GET[self::RECOVER] ?? null;
        $coupon = $_GET[self::COUPON] ?? null;
        if (!\is_string($token) && !\is_string($coupon)) {
            return;
        }
        AskFirst::protect();
        if (\is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token) === 1) {
            if (!AskFirst::confirmed(self::CONFIRM)) {
                AskFirst::ask(
                    __('Bring back the cart you left at checkout to this browser? Items already in your cart here stay, and the reminded ones join them. The link works once.', 'orillacart'),
                    self::CONFIRM,
                    __('Bring back my cart', 'orillacart'),
                    __('Your cart', 'orillacart'),
                );
            }
            $this->give($this->carts->recover($token, $this->shopper->cart()));
        }
        // Counted as codes typed at checkout are: the cart shows whether a code holds, so the link must not be a
        // way to try codes without end.
        if (\is_string($coupon) && $this->limits->hit('coupons', 'ip:' . ClientAddress::of($_SERVER)) === null) {
            $code = mb_substr(sanitize_text_field(wp_unslash($coupon)), 0, 100);
            $this->give($this->codes->offerCoupon($this->shopper->cart(), $code));
        }
        wp_safe_redirect(remove_query_arg([self::RECOVER, self::COUPON]), 303);
        exit;
    }

    /** The cart's token to the browser, and to the rest of this request. */
    private function give(#[\SensitiveParameter] ?string $token): void
    {
        if ($token === null) {
            return;
        }
        SiteCookies::send(CartOwner::COOKIE, $token, CartRetention::keepSeconds());
    }
}
