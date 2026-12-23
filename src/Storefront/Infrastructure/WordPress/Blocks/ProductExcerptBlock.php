<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductForBlock;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductParts;

/**
 * The product's short description in the shopper's language, and the chosen variation's text below it; or only its first
 * words, for lists.
 */
final readonly class ProductExcerptBlock implements BlockDefinition
{
    public function __construct(private ProductParts $parts) {}

    public static function name(): string
    {
        return 'orillacart/product-excerpt';
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $id = ProductForBlock::id($attributes, $context);

        if ($id === null) {
            return '';
        }
        $words = $attributes['words'] ?? 0;

        return \is_int($words) && $words > 0 ? $this->parts->summary($id, min(100, $words)) : $this->parts->excerpt($id);
    }
}
