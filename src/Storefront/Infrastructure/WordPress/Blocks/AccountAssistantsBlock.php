<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * The assistants linked to a customer's account.
 */
final readonly class AccountAssistantsBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-assistants';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountAssistantListBlock::name());
    }
}
