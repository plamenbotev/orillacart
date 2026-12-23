<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockMarkup;

/**
 * The tax exemption of a customer's account.
 */
final readonly class AccountTaxExemptionsBlock extends ArrangedBlock
{
    public static function name(): string
    {
        return 'orillacart/account-tax-exemptions';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountTaxCertificatesBlock::name());
    }
}
