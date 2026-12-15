<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\Events;

use OrillaCart\Agents\Application\AgentOrderUpdates;
use OrillaCart\Ordering\Domain\Event\OrderChanged;
use OrillaCart\Ordering\Domain\Event\OrderPaid;
use OrillaCart\Ordering\Domain\Event\OrderRefunded;
use OrillaCart\Ordering\Domain\Event\OrderStatusChanged;
use OrillaCart\Shipping\Domain\Event\ConsignmentBooked;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * What changes an order for its buyer is told to the agent that prepared it (PLAN 684): from the events themselves,
 * so the update is queued with the change. That it was placed is told by RecordAgentOrders, once the session knows
 * its order.
 */
final readonly class TellAgentsOfOrders
{
    public function __construct(private AgentOrderUpdates $updates) {}

    #[AsEventListener]
    public function paid(OrderPaid $event): void
    {
        $this->updates->changed($event->orderId);
    }

    #[AsEventListener]
    public function moved(OrderStatusChanged $event): void
    {
        $this->updates->changed($event->orderId);
    }

    #[AsEventListener]
    public function refunded(OrderRefunded $event): void
    {
        $this->updates->changed($event->orderId);
    }

    #[AsEventListener]
    public function edited(OrderChanged $event): void
    {
        $this->updates->changed($event->orderId);
    }

    #[AsEventListener]
    public function shipmentBooked(ConsignmentBooked $event): void
    {
        $this->updates->changed($event->orderId);
    }
}
