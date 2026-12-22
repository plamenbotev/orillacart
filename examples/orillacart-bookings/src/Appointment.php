<?php

declare(strict_types=1);

namespace Acme\Bookings;

/** An appointment, as the shop's store keeps it: it goes when its order does. */
final class Appointment
{
    public function __construct(
        public readonly int $order,
        public readonly \DateTimeImmutable $startsAt,
        public readonly string $note = '',
    ) {}
}
