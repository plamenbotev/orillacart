<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * How many orders one delivery slot of a carrier holds on one day (PLAN 1071). Its count is changed only by
 * statements the database runs whole: a place is taken only while the count is under the slot's limit, so two
 * orders placed at once cannot both take the last place.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'delivery_bookings')]
class DeliveryBooking
{
    public function __construct(
        /** The carrier and slot, as an order's delivery key names them: "5:morning". */
        #[ORM\Id]
        #[ORM\Column(name: 'delivery_key', length: 60)]
        public readonly string $key,
        /** The day, in the shop's calendar. */
        #[ORM\Id]
        #[ORM\Column(type: 'date_immutable')]
        public readonly \DateTimeImmutable $day,
        #[ORM\Column(options: ['default' => 0])]
        public readonly int $booked = 0,
    ) {}
}
