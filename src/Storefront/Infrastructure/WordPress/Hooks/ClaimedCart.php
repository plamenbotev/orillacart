<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Hooks;

use OrillaCart\Cart\Application\CartChanges;
use OrillaCart\Cart\Application\CartRetention;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Shared\Http\SiteCookies;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Storefront\Infrastructure\WordPress\Shopper;

/**
 * A customer who logged in with a visitor's cart in the browser: on the first page they open, the cart becomes
 * theirs (CartChanges::claim()), and the browser gets its new token. Reading a cart changes nothing, so this is
 * where it happens; after the reminder's and the agent's links (priority 0), which put a cart in the browser.
 */
#[AsHook('template_redirect', priority: 2)]
final readonly class ClaimedCart
{
    public function __construct(
        private CartChanges $carts,
        private Shopper $shopper,
    ) {}

    public function __invoke(): void
    {
        $owner = $this->shopper->cart();
        if ($owner->customerId === null || $owner->token === null) {
            return;
        }
        $token = $this->carts->claim($owner);
        if ($token === null) {
            return;
        }
        SiteCookies::send(CartOwner::COOKIE, $token, CartRetention::keepSeconds());
    }
}
