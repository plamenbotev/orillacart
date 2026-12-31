<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Checkout\Application\PayNow;
use OrillaCart\Payment\Application\Payments;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * The ways to pay an order still unpaid; nothing for one that is paid.
 */
final readonly class OrderPayNowBlock extends OrderPartBlock
{
    public function __construct(
        OrderOnPage $orderPage,
        TemplateRenderer $templates,
        private PayNow $payNow,
        private Payments $payments,
    ) {
        parent::__construct($orderPage, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/order-pay-now';
    }

    protected function read(): array
    {
        $order = $this->orderPage->order();

        if ($order === null || !$order->payable) {
            return [];
        }
        $retry = $this->payments->canRetryMissingForm($order->number);

        return [
            'pay_methods' => $retry === false ? [] : $this->payNow->methods($order),
            'payment_form_unavailable' => $retry !== null,
        ];
    }
}
