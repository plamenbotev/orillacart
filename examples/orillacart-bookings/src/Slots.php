<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Data\Database;

/**
 * Which times are taken. In a table of the plugin's own, since the shop's store has no rule that no two are alike: of two
 * customers who take one time at once, the database's key lets one in.
 */
final readonly class Slots
{
    public function __construct(private Database $database) {}

    /** Whether the order has the time now; false when another came first. */
    public function take(\DateTimeImmutable $startsAt, int $order): bool
    {
        return $this->database->execute('INSERT IGNORE INTO {slots} (starts_at, order_id) VALUES (?, ?)', [$startsAt, $order]) === 1;
    }

    public function free(\DateTimeImmutable $startsAt): void
    {
        $this->database->execute('DELETE FROM {slots} WHERE starts_at = ?', [$startsAt]);
    }

    public function freeOrder(int $order): void
    {
        $this->database->execute('DELETE FROM {slots} WHERE order_id = ?', [$order]);
    }

    public function forgetBefore(\DateTimeImmutable $moment): void
    {
        $this->database->execute('DELETE FROM {slots} WHERE starts_at < ?', [$moment]);
    }

    /** @return list<int> the taken times, as Unix times */
    public function taken(\DateTimeImmutable $from, \DateTimeImmutable $before): array
    {
        return array_map(
            static fn(array $row): int => new \DateTimeImmutable(\is_string($row['starts_at']) ? $row['starts_at'] : '', new \DateTimeZone('UTC'))->getTimestamp(),
            $this->database->rows('SELECT starts_at FROM {slots} WHERE starts_at >= ? AND starts_at < ?', [$from, $before]),
        );
    }
}
