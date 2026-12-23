<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\LinePictures;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ReviewLinks;

/**
 * What was ordered, with a link to review each once it arrived.
 */
final readonly class OrderItemsBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private ReviewLinks $reviewLinks,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-items';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        return $order === null ? [] : ['review_links' => $this->reviewLinks->forOrder($order), 'pictures' => LinePictures::of($order->lines)];
    }
}
