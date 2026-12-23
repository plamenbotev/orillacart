<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\CartOnPage;

/**
 * One part of the cart, inside a Cart block.
 */
abstract readonly class CartPartBlock extends PartBlock
{
    public function __construct(
        protected CartOnPage $cart,
        TemplateRenderer $templates,
    ) {
        parent::__construct($cart, $templates);
    }
}
