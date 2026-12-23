<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;

/**
 * The sections of a customer's account, a block for each, of which the page shows the one the customer chose.
 */
final readonly class AccountSectionsBlock implements HoldsBlocks
{
    public function __construct(private AccountOnPage $account) {}

    public static function name(): string
    {
        return 'orillacart/account-sections';
    }

    public function layout(): string
    {
        return BlockMarkup::of(
            AccountOrdersBlock::name(),
            AccountOrderBlock::name(),
            AccountDownloadsBlock::name(),
            AccountAddressesBlock::name(),
            AccountEmailsBlock::name(),
            AccountWishlistBlock::name(),
            AccountAssistantsBlock::name(),
            AccountTaxExemptionsBlock::name(),
        );
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $section = $this->account->section();

        return $section === null ? '' : $context->state('orillacart/account-' . $section, $this->layout());
    }
}
