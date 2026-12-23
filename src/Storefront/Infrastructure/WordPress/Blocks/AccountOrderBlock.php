<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Application\ReceiptHandles;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;

/**
 * One order in a customer's account: which it is, and an Order block with its parts.
 */
final readonly class AccountOrderBlock implements HoldsBlocks
{
    public function __construct(
        private AccountOnPage $account,
        private OrderService $orders,
        private OrderOnPage $orderPage,
    ) {}

    public static function name(): string
    {
        return 'orillacart/account-order';
    }

    public function layout(): string
    {
        return BlockMarkup::of(AccountOrderHeadingBlock::name(), OrderBlock::name());
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $customer = $this->account->customer();
        if ($customer === null) {
            return '';
        }
        try {
            $order = $this->orders->customerOrder($customer->id, AccountOnPage::orderAsked());
        } catch (OrderNotFound) {
            return $context->inside($this->layout());
        }

        // The order's handle, not a token: the logged-in owner is enough for its forms (ReceiptHandles).
        return $this->orderPage->during($order, ReceiptHandles::of($order->number), false, fn(): string => $context->inside($this->layout()));
    }
}
