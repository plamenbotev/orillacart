<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * What the customer is to do or know now: how to pay what waits for its payment, and a newsletter to confirm.
 */
final readonly class OrderNoticesBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private Newsletter $newsletter,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-notices';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        return $order === null ? [] : ['newsletter_pending' => $this->newsletter->isPending($order->email)];
    }
}
