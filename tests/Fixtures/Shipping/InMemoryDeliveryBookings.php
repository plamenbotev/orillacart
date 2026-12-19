<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Application\DeliveryBookings;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/** The places in memory, with the database's rules: a place is taken only under the limit, inside a transaction. */
final class InMemoryDeliveryBookings implements DeliveryBookings
{
    /** @var array<string, int> by "key|Y-m-d" */
    public array $booked = [];

    public function __construct(private readonly ?ImmediateTransactions $transactions = null) {}

    public function take(string $key, \DateTimeImmutable $day, ?int $limit): bool
    {
        $this->transactions?->written('A delivery slot\'s place');
        $at = $key . '|' . $day->format('Y-m-d');
        if ($limit !== null && ($this->booked[$at] ?? 0) >= $limit) {
            return false;
        }
        $this->booked[$at] = ($this->booked[$at] ?? 0) + 1;

        return true;
    }

    public function giveBack(string $key, \DateTimeImmutable $day): void
    {
        $this->transactions?->written('A delivery slot\'s place');
        $at = $key . '|' . $day->format('Y-m-d');
        $this->booked[$at] = max(0, ($this->booked[$at] ?? 0) - 1);
    }

    public function booked(string $carrier, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $found = [];
        foreach ($this->booked as $at => $count) {
            [$key, $day] = explode('|', $at, 2);
            if ($count > 0 && str_starts_with($key, $carrier) && $day >= $from->format('Y-m-d') && $day <= $until->format('Y-m-d')) {
                $found[$day . '|' . substr($key, \strlen($carrier))] = $count;
            }
        }

        return $found;
    }
}
