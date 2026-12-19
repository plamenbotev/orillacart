<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

/**
 * The places orders hold in the carriers' delivery slots, by slot and day (PLAN 1071). Changed in the transaction
 * of the order that takes or gives back a place.
 */
interface DeliveryBookings
{
    /**
     * One more order in the slot on that day, when it has room: the database checks the count and adds to it in one
     * statement, so two orders at once cannot both take its last place.
     *
     * @param string   $key   the carrier and slot: "5:morning"
     * @param int|null $limit how many orders the slot takes a day; null for no limit
     *
     * @return bool false when the slot is full, and nothing was taken
     */
    public function take(string $key, \DateTimeImmutable $day, ?int $limit): bool;

    /** One order fewer in the slot on that day: a cancelled order's place is free again. */
    public function giveBack(string $key, \DateTimeImmutable $day): void;

    /**
     * @param string $carrier the start of the keys: "5:"
     *
     * @return array<string, int> the orders each slot of the carrier holds from one day to another, by "Y-m-d|slot"
     */
    public function booked(string $carrier, \DateTimeImmutable $from, \DateTimeImmutable $until): array;
}
