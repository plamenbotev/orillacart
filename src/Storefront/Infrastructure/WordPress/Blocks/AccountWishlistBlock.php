<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * The wishlist in a customer's account.
 */
final readonly class AccountWishlistBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-wishlist';
    }

    public function layout(): string
    {
        return BlockMarkup::of(WishlistBlock::name());
    }
}
