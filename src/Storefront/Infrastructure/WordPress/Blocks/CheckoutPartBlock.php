<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Storefront\Infrastructure\WordPress\CheckoutOnPage;

/**
 * One part of the checkout, inside a Checkout form block. A form has each of its fields once: a part the page holds
 * twice is drawn where it comes first.
 */
abstract readonly class CheckoutPartBlock extends PartBlock
{
    public function __construct(
        protected CheckoutOnPage $checkout,
        TemplateRenderer $templates,
    ) {
        parent::__construct($checkout, $templates);
    }

    public function render(array $attributes, BlockContext $context): string
    {
        return $this->checkout->draws(static::name()) ? parent::render($attributes, $context) : '';
    }
}
