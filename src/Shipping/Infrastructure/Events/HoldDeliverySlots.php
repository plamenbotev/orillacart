<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Infrastructure\Events;

use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\Event\OrderPlaced;
use OrillaCart\Ordering\Domain\Event\OrderStatusChanged;
use OrillaCart\Shipping\Application\DeliveryDays;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * An order placed with a delivery slot takes its place there, in the placing transaction, or is refused when the
 * slot filled meanwhile (PLAN 1071). One cancelled, failed or refunded gives it back; one opened again takes it
 * back. A test order holds no place (design 62).
 */
final readonly class HoldDeliverySlots
{
    public function __construct(private OrderService $orders, private DeliveryDays $days) {}

    #[AsEventListener]
    public function placed(OrderPlaced $event): void
    {
        $held = $this->orders->deliveryHeld($event->orderId);
        if ($held !== null) {
            $this->days->hold($held['key'], $held['day']);
        }
    }

    #[AsEventListener]
    public function statusChanged(OrderStatusChanged $event): void
    {
        if ($event->status->isClosed() === $event->previous->isClosed()) {
            return;
        }
        $held = $this->orders->deliveryHeld($event->orderId);
        if ($held === null) {
            return;
        }
        if ($event->status->isClosed()) {
            $this->days->release($held['key'], $held['day']);
        } else {
            $this->days->hold($held['key'], $held['day'], false);
        }
    }
}
