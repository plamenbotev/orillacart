<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;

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
        private AgentCommerceSwitch $switch,
        private OrderService $orders,
        private Jobs $jobs,
    ) {}

    public function changed(int $orderId): void
    {
        if (!$this->switch->on()) {
            return;
        }
        $sessions = $this->sessions->ofOrder($orderId);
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
            $this->jobs->push(TellAgentOfOrder::TYPE, ['order' => $orderId, 'session' => $session->id(), 'event' => self::uuid()], 'order:' . $orderId . ':' . $session->id());
        }
    }

    /** A random UUID (version 4), the message's Webhook-Id: the same on every try of it. */
    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0F | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3F | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
