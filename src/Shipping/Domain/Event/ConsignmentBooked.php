<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * An order's shipment has its number: a courier booked it, or the shop sent it itself. The customer can follow it from
 * now. Announced as the action orillacart_shipment_booked with the order number, the shipment's id, who carries it and
 * its number.
 */
final readonly class ConsignmentBooked implements PublicEvent
{
    public function __construct(
        public int $orderId,
        public int $consignmentId,
        public string $carrier,
        public string $number,
    ) {}

    public function hookName(): string
    {
        return 'shipment_booked';
    }

    public function hookArguments(): array
    {
        return [$this->orderId, $this->consignmentId, $this->carrier, $this->number];
    }
}
