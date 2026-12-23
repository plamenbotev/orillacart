<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The sections of the account, and the way out of it.
 */
final readonly class AccountMenuBlock extends CustomerPartBlock
{
    public static function name(): string
    {
        return 'orillacart/account-menu';
    }
}
