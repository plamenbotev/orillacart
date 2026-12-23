<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * The addresses of a customer's account.
 */
final readonly class AccountAddressesBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-addresses';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountAddressBookBlock::name());
    }
}
