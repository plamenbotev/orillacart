<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Infrastructure\Events;

use OrillaCart\Catalog\Domain\Event\ProductChanged;
use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Integrations\Application\Webhooks;
use OrillaCart\Integrations\Application\WebhookTopics;
use OrillaCart\Inventory\Domain\Event\StockChanged;
use OrillaCart\Ordering\Domain\Event\OrderDeleted;
use OrillaCart\Ordering\Domain\Event\OrderPaid;
use OrillaCart\Ordering\Domain\Event\OrderPlaced;
use OrillaCart\Ordering\Domain\Event\OrderRefunded;
use OrillaCart\Ordering\Domain\Event\OrderStatusChanged;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Turns the shop's events, and those add-ons declare for webhooks, into webhook deliveries, from the domain events themselves, inside the transaction
 * they happen in: the delivery job is part of the change, so a process killed between the commit and the push
 * cannot lose it, and a change rolled back announces nothing. The data a webhook carries is what the event
 * announces to WordPress too (its hook arguments), so add-ons and webhooks see one and the same event. A test
 * order is announced to nobody outside (design 62).
 */
final readonly class AnnounceToWebhooks
{
    public function __construct(private Webhooks $webhooks, private OrderRepository $orders, private InstalledExtensions $extensions) {}

    #[AsEventListener]
    public function orderPlaced(OrderPlaced $event): void
    {
        if ($this->test($event->orderId)) {
            return;
        }
        $this->webhooks->announce(WebhookTopics::ORDER_PLACED, ['order' => $event->orderId]);
    }

    #[AsEventListener]
    public function orderPaid(OrderPaid $event): void
    {
        if ($this->test($event->orderId)) {
            return;
        }
        $this->webhooks->announce(WebhookTopics::ORDER_PAID, ['order' => $event->orderId]);
    }

    #[AsEventListener]
    public function orderStatusChanged(OrderStatusChanged $event): void
    {
        if ($this->test($event->orderId)) {
            return;
        }
        $this->webhooks->announce(WebhookTopics::ORDER_STATUS_CHANGED, ['order' => $event->orderId, 'status' => $event->status->value, 'previous_status' => $event->previous->value]);
    }

    #[AsEventListener]
    public function orderRefunded(OrderRefunded $event): void
    {
        if ($this->test($event->orderId)) {
            return;
        }
        $this->webhooks->announce(WebhookTopics::ORDER_REFUNDED, ['order' => $event->orderId, 'amount' => $event->amount, 'refunded_in_full' => $event->full]);
    }

    #[AsEventListener]
    public function orderDeleted(OrderDeleted $event): void
    {
        if ($event->test) {
            return;
        }
        $this->webhooks->announce(WebhookTopics::ORDER_DELETED, ['order' => $event->orderId]);
    }

    #[AsEventListener]
    public function productChanged(ProductChanged $event): void
    {
        $this->webhooks->announce(WebhookTopics::PRODUCT_CHANGED, ['product' => $event->productId]);
    }

    #[AsEventListener]
    public function stockChanged(StockChanged $event): void
    {
        $this->webhooks->announce(WebhookTopics::STOCK_CHANGED, ['item' => $event->item, 'before' => $event->before, 'after' => $event->after]);
    }

    /** An add-on's own event, when it says webhooks may tell of it: its values by the names it declares. */
    #[AsEventListener]
    public function addOnEvent(AddOnEvent $event): void
    {
        $declared = array_find($this->extensions->addOnEvents(), static fn(EventDeclaration $one): bool => $one->name === $event->name);
        if ($declared?->webhook !== true) {
            return;
        }
        $values = array_combine(array_keys($declared->values), $event->hookArguments());
        $order = $declared->order === null ? null : $values[$declared->order];
        if (\is_int($order) && $this->test($order)) {
            return;
        }
        $this->webhooks->announce(WebhookTopics::ADD_ON . $event->name, $values);
    }

    /** A test order is told to no other system (design 62). */
    private function test(int $orderId): bool
    {
        return $this->orders->find($orderId)?->isTest() === true;
    }

}
