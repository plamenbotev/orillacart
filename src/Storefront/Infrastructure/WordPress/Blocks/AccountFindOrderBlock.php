<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The link to an order placed without an account, by email.
 */
final readonly class AccountFindOrderBlock extends VisitorPartBlock
{
    public static function name(): string
    {
        return 'orillacart/account-find-order';
    }
}
