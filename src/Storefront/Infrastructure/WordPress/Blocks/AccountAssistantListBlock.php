<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * The assistants that may shop as the customer.
 */
final readonly class AccountAssistantListBlock extends CustomerPartBlock
{
    public static function name(): string
    {
        return 'orillacart/account-assistant-list';
    }
}
