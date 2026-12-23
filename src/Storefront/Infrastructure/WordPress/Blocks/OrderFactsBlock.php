<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Invoicing\Application\Invoices;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * The order at a glance: its number, day, status, total and payment, and its invoices.
 */
final readonly class OrderFactsBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private Invoices $invoices,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-facts';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        return $order === null ? [] : ['invoices' => $this->invoices->ofOrder($order->number)];
    }
}
