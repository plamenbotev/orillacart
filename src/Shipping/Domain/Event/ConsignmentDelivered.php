<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * A shipment arrived, as its courier or the shop says; the order may have others on their way. Announced as the action
 * orillacart_shipment_delivered with the order number and the shipment's id.
 */
final readonly class ConsignmentDelivered implements PublicEvent
{
    public function __construct(
        public int $orderId,
        public int $consignmentId,
    ) {}

    public function hookName(): string
    {
        return 'shipment_delivered';
    }

    public function hookArguments(): array
    {
        return [$this->orderId, $this->consignmentId];
    }
}
