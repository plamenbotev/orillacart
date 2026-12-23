<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * What a customer's account says of the emails they get.
 */
final readonly class AccountEmailsBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-emails';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountEmailChoicesBlock::name());
    }
}
