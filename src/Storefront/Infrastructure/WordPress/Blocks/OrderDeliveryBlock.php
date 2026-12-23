<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shipping\Application\ShipmentTracking;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * What was sent, with how to follow it, the day chosen for delivery and the pickup point.
 */
final readonly class OrderDeliveryBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private ShipmentTracking $shipments,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-delivery';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        return $order === null ? [] : ['shipments' => $this->shipments->forOrder($order->number)];
    }
}
