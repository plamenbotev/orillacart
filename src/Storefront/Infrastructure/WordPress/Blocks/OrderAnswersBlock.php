<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

/**
 * What the customer answered to the checkout's further questions.
 */
final readonly class OrderAnswersBlock extends OrderPartBlock
{
    public static function name(): string
    {
        return 'orillacart/order-answers';
    }
}
