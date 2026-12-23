<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Shared\Security\Uuid;

/**
 * An order from an agent's checkout session changed (placed, paid, moved along, a shipment booked, refunded): the
 * agent's platform is told, if its profile says where (PLAN 684). Queued with the change, sent by TellAgentOfOrder.
 * One update waits per order and session: changes that come together are one message, of the order as it is when
 * it is sent. A test order is told to nobody (design 62).
 */
final readonly class AgentOrderUpdates
{
    public function __construct(
        private AgentCheckoutRepository $sessions,
        private ServedPlatforms $served,
        private OrderService $orders,
        private Jobs $jobs,
    ) {}

    public function changed(int $orderId): void
    {
        $sessions = array_filter($this->sessions->ofOrder($orderId), fn(AgentCheckout $session): bool => $this->served->serves($session->agent()));
        if ($sessions === []) {
            return;
        }
        try {
            if ($this->orders->order($orderId)->test) {
                return;
            }
        } catch (OrderNotFound) {
            return;
        }
        foreach ($sessions as $session) {
            // The event's id, the message's Webhook-Id: made once here, so every try of it sends the same.
            $this->jobs->push(TellAgentOfOrder::TYPE, ['order' => $orderId, 'session' => $session->id(), 'event' => Uuid::random()], 'order:' . $orderId . ':' . $session->id());
        }
    }
}
