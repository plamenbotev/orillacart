<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * One part of an order's page, inside an Order block.
 */
abstract readonly class OrderPartBlock extends PartBlock
{
    public function __construct(
        protected OrderOnPage $orderPage,
        TemplateRenderer $templates,
    ) {
        parent::__construct($orderPage, $templates);
    }
}
