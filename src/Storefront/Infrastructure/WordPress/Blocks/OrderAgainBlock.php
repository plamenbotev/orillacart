<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;

/**
 * Puts the same items in the cart again.
 */
final readonly class OrderAgainBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private ShopLinks $links,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-again';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        return $order === null ? [] : ['links' => $this->links->pages()];
    }
}
