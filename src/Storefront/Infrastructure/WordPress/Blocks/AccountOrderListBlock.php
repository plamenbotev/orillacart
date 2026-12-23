<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Ordering\Application\Dto\OrderPageView;
use OrillaCart\Ordering\Application\Dto\OrderQuery;
use OrillaCart\Ordering\Application\Dto\OrderSummaryView;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Storefront\Infrastructure\WordPress\AccountOnPage;
use OrillaCart\Storefront\Infrastructure\WordPress\PageWindow;

/**
 * The customer's orders, ten to a page (?orders-page=N).
 */
final readonly class AccountOrderListBlock extends CustomerPartBlock
{
    private const int PER_PAGE = 10;

    public function __construct(
        AccountOnPage $account,
        TemplateRenderer $templates,
        private OrderService $orders,
        private SettingsService $settings,
    ) {
        parent::__construct($account, $templates);
    }

    public static function name(): string
    {
        return 'orillacart/account-order-list';
    }

    protected function read(): array
    {
        $here = (string) get_permalink();
        $page = $this->orders->orders(new OrderQuery(customerId: $this->account->customer()->id ?? 0, page: max(1, AccountOnPage::number('orders-page')), perPage: self::PER_PAGE));
        $urls = [];
        foreach ($page->orders as $order) {
            $urls[$order->number] = add_query_arg('order', $order->number, $here);
        }

        return ['orders' => $page, 'order_urls' => $urls, 'page_links' => PageWindow::links($page->page, $page->pages, static fn(int $number): string => $number === 1 ? $here : add_query_arg('orders-page', $number, $here))];
    }

    protected function sample(): array
    {
        $currency = $this->settings->current()->currency;

        return [
            'orders' => new OrderPageView([
                new OrderSummaryView(1002, 'processing', '', '', null, 1, '15', $currency, '', '2026-02-20T10:00:00+00:00'),
                new OrderSummaryView(1001, 'completed', '', '', null, 3, '60', $currency, '', '2026-01-15T10:00:00+00:00'),
            ], 2, 1, 1),
            'order_urls' => [1001 => '#', 1002 => '#'],
            'page_links' => [],
        ];
    }
}
