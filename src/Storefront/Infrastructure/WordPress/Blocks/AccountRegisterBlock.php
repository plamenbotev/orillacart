<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * Making an account, where the shop makes them.
 */
final readonly class AccountRegisterBlock extends VisitorPartBlock
{
    public static function name(): string
    {
        return 'orillacart/account-register';
    }
}
