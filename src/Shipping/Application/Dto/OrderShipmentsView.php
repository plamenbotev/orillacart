<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * An order's shipments, what is left to send, and how the shop can send it: booked with its carrier's courier,
 * or sent by the shop itself with tracking numbers it enters.
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class OrderShipmentsView
{
    /**
     * @param bool                  $bookable  the order's carrier books shipments with its courier
     * @param string|null           $carrier   that carrier, or the one the order ships with
     * @param list<ConsignmentView> $shipments oldest first
     * @param list<ShippedItemView> $left      the items not in a shipment yet
     * @param bool                  $sendable  the order can ship what is left
     * @param string|null           $pickup    the shop's place the customer collects the order from, for a pickup
     * @param bool                  $collectable the shop can say it is ready there, and that it was collected
     */
    public function __construct(
        public bool $bookable,
        public ?string $carrier,
        public array $shipments,
        public array $left = [],
        public bool $sendable = false,
        public ?string $pickup = null,
        public bool $collectable = false,
        /** @var list<CustomsLackView> what customs asks about what is left to send, and the shop does not say; empty when it crosses no customs border */
        public array $customsLacking = [],
    ) {}
}
