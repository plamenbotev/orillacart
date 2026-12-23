<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * The orders of a customer's account.
 */
final readonly class AccountOrdersBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-orders';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountOrderListBlock::name());
    }
}
