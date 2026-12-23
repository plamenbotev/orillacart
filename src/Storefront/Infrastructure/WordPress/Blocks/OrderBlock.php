<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * An order as its customer sees it, after checkout (by a link to it) and in their account: its parts, and whatever
 * the owner puts between them. Nothing where no order is shown.
 */
final readonly class OrderBlock implements HoldsBlocks
{
    public function __construct(
        private OrderOnPage $orderPage,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/order';
    }

    public function layout(): string
    {
        return implode("\n", [
            BlockMarkup::of(
                OrderThanksBlock::name(),
                OrderFactsBlock::name(),
                OrderNoticesBlock::name(),
                OrderPayNowBlock::name(),
                OrderDownloadsBlock::name(),
            ),
            BlockMarkup::group('orillacart-slip', BlockMarkup::of(OrderItemsBlock::name(), OrderTotalsBlock::name())),
            BlockMarkup::of(OrderMessagesBlock::name()),
            BlockMarkup::group('orillacart-order__places', BlockMarkup::of(OrderAddressesBlock::name(), OrderDeliveryBlock::name())),
            BlockMarkup::of(OrderReturnsBlock::name(), OrderAnswersBlock::name(), OrderAgainBlock::name()),
        ]);
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $order = $this->orderPage->order();

        return $order === null ? '' : $this->templates->render('storefront/_order.html.twig', ['order' => $order, 'inside' => $context->inside($this->layout())]);
    }
}
