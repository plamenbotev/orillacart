<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Application\ReceiptHandles;
use OrillaCart\Ordering\Application\ReceiptLinkExpired;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\AnalyticsEvents;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\KeptTokens;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\PrivatePages;
use OrillaCart\Storefront\Infrastructure\WordPress\OrderOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontOrderLinks;

/**
 * The checkout page (design 86): one block for the form that takes an order, and one for the order customers come
 * back to after placing it (?orillacart_order=a signed link), of which the page shows the one that holds.
 */
final readonly class CheckoutBlock implements HoldsBlocks
{
    public function __construct(
        private OrderService $orders,
        private OrderOnPage $orderPage,
        private ShopLinks $links,
        private TemplateRenderer $templates,
        private AnalyticsEvents $analytics,
    ) {}

    public static function name(): string
    {
        return 'orillacart/checkout';
    }

    public function layout(): string
    {
        return BlockMarkup::of(CheckoutFormBlock::name(), OrderBlock::name());
    }

    public function render(array $attributes, BlockContext $context): string
    {
        // The shopper's cart, or their order: on whatever page it is, page caches keep none of it.
        PrivatePages::markPrivate();
        // From the receipt's link, kept in the browser since it was opened (KeptTokens).
        $receipt = KeptTokens::token(StorefrontOrderLinks::RECEIPT_QUERY);

        return $receipt === null
            ? $context->state(CheckoutFormBlock::name(), $this->layout())
            : $this->order($receipt, $context);
    }

    /**
     * The order a link the shop made is for: only the customer was given it, by the checkout and the emails, so
     * it shows the order to whoever has it, for ReceiptLinks::VALID_DAYS. An older one offers a new one, by email.
     */
    private function order(#[\SensitiveParameter] string $receipt, BlockContext $context): string
    {
        if ($receipt === '') {
            return $this->none(__('This page shows your order for an hour after you open its link: open the link in your email again.', 'orillacart'));
        }
        try {
            $order = $this->orders->byReceipt($receipt);
        } catch (ReceiptLinkExpired) {
            return $this->templates->render('storefront/receipt-expired.html.twig', ['receipt' => self::handle($receipt, (int) strtok($receipt, '-')), 'links' => $this->links->pages()]);
        } catch (OrderNotFound) {
            return $this->none(__('There is no order at this address.', 'orillacart'));
        }

        return $this->orderPage->during($order, self::handle($receipt, $order->number), true, fn(): string => $context->state(OrderBlock::name(), $this->layout()))
            . (OrderStatus::from($order->status)->isCalledOff() ? '' : $this->analytics->purchase($order));
    }

    private function none(string $why): string
    {
        return $this->templates->render('storefront/_checkout_problem.html.twig', ['problem' => $why, 'links' => $this->links->pages()]);
    }

    /**
     * What the page's forms say they are for: the order's handle when the token went into the browser's cookies
     * (KeptTokens), so the page holds no token; the token itself only when the address still carried it.
     */
    private static function handle(#[\SensitiveParameter] string $receipt, int $orderNumber): string
    {
        return KeptTokens::kept(StorefrontOrderLinks::RECEIPT_QUERY) ? ReceiptHandles::of($orderNumber) : $receipt;
    }
}
