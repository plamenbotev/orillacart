<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Settings\Application\SettingsService;

/**
 * The order while the checkout page or the customer's account draws the Order block and the blocks inside it.
 */
final class OrderOnPage implements PageData
{
    /** @var array{order: OrderView, receipt: string, placed: bool}|null */
    private ?array $shown = null;

    public function __construct(
        private readonly SettingsService $settings,
    ) {}

    /**
     * @param string            $receipt what the page's forms say they are for: the order's handle, whose token the browser keeps
     *                                   where scripts cannot read it, or a link's token when the address still carried one
     * @param bool              $placed  shown after ordering, by the order's link: the customer is thanked for it
     * @param \Closure(): string $draw    draws the Order block, whose parts read the order with shown()
     */
    public function during(OrderView $order, #[\SensitiveParameter] string $receipt, bool $placed, \Closure $draw): string
    {
        $before = $this->shown;
        $this->shown = ['order' => $order, 'receipt' => $receipt, 'placed' => $placed];
        try {
            return $draw();
        } finally {
            $this->shown = $before;
        }
    }

    /**
     * order: the order; receipt: what its forms say they are for; placed: whether to thank the customer.
     */
    public function shown(): ?array
    {
        return $this->shown;
    }

    /** The order being drawn; null while none is. */
    public function order(): ?OrderView
    {
        return $this->shown['order'] ?? null;
    }

    public function example(): array
    {
        $line = static fn(string $name, int $quantity, string $price, string $total): OrderLineView => new OrderLineView(0, null, $name, null, [], $quantity, $price, $total, '0');
        $settings = $this->settings->current();

        return ['order' => new OrderView(
            1001,
            'processing',
            'customer@example.com',
            new AddressData(__('Example', 'orillacart'), __('Customer', 'orillacart'), '1 Main Street', 'Springfield', '12345', $settings->shopCountry ?? 'US', '+1 555 010 0000'),
            null,
            [
                $line(__('An example product', 'orillacart'), 2, '20', '40'),
                $line(__('Another product', 'orillacart'), 1, '15', '15'),
            ],
            __('Delivery', 'orillacart'),
            '5',
            '0',
            [],
            '55',
            '0',
            '60',
            $settings->currency,
            null,
            __('Bank transfer', 'orillacart'),
            '',
            __('Please leave it at the door.', 'orillacart'),
            '2026-01-15T10:00:00+00:00',
            null,
            null,
            null,
            [],
            [],
            amountDue: '60',
        ), 'receipt' => '', 'placed' => true];
    }
}
