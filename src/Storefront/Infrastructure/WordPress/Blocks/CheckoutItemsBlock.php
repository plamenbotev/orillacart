<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Storefront\Infrastructure\WordPress\LinePictures;

/**
 * What is being ordered.
 */
final readonly class CheckoutItemsBlock extends CheckoutPartBlock
{
    public static function name(): string
    {
        return 'orillacart/checkout-items';
    }

    protected function read(): array
    {
        $summary = $this->checkout->shown()['summary'] ?? null;

        return ['pictures' => $summary instanceof CheckoutView ? LinePictures::of($summary->lines) : []];
    }
}
