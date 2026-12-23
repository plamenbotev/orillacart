<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * What the Customer account block shows a visitor: the ways into an account, and to an order placed without one.
 */
final readonly class AccountVisitorBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-visitor';
    }

    public function layout(): string
    {
        return BlockMarkup::group('orillacart-account__entry', BlockMarkup::of(
            AccountLoginBlock::name(),
            AccountRegisterBlock::name(),
            AccountFindOrderBlock::name(),
            WishlistBlock::name(),
        ));
    }
}
