<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * What the Customer account block shows a customer: the menu, and the section they chose.
 */
final readonly class AccountCustomerBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-customer';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountMenuBlock::name(), AccountSectionsBlock::name());
    }
}
