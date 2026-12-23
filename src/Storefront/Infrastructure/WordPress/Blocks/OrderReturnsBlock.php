<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Returns\Application\Returns;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * The order's returns, and asking to send items back while the shop takes them.
 */
final readonly class OrderReturnsBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private Returns $returns,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-returns';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        return $order === null ? [] : ['returns' => $this->returns->forCustomer($order->number)];
    }
}
