<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * The files of a customer's account.
 */
final readonly class AccountDownloadsBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-downloads';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountFilesBlock::name());
    }
}
