<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Command: book a shipment for the order with its carrier's courier: some of its items, or all that have not
 * gone yet.
 */
final readonly class BookShipment
{
    /**
     * @param list<ShipItem>|null $items what it carries, at least one; left out (null) for everything left to send, never an empty list (PLAN 1141)
     */
    public function __construct(
        /** How many parcels the shop packs it in. */
        #[Assert\Range(min: 1, max: 50)]
        public int $parcels = 1,
        #[Assert\Valid]
        #[Assert\Count(min: 1, max: 500)]
        public ?array $items = null,
    ) {}
}
