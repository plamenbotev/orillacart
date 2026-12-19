<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shipping\Application\DeliveryBookings;
use OrillaCart\Shipping\Domain\DeliveryBooking;

/** The places in their table, each taken or given back by a statement the database runs whole. */
final readonly class DbalDeliveryBookings implements DeliveryBookings
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function take(string $key, \DateTimeImmutable $day, ?int $limit): bool
    {
        $connection = $this->entityManager->getConnection();
        $table = $this->table();
        $date = $day->format('Y-m-d');
        // The row first, empty, so the count below is a conditional change of one row the database locks.
        $connection->executeStatement("INSERT INTO {$table} (delivery_key, day, booked) VALUES (?, ?, 0) ON DUPLICATE KEY UPDATE booked = booked", [$key, $date]);

        return $connection->executeStatement(
            "UPDATE {$table} SET booked = booked + 1 WHERE delivery_key = ? AND day = ?" . ($limit === null ? '' : ' AND booked < ?'),
            $limit === null ? [$key, $date] : [$key, $date, $limit],
        ) === 1;
    }

    public function giveBack(string $key, \DateTimeImmutable $day): void
    {
        $this->entityManager->getConnection()->executeStatement("UPDATE {$this->table()} SET booked = booked - 1 WHERE delivery_key = ? AND day = ? AND booked > 0", [$key, $day->format('Y-m-d')]);
    }

    public function booked(string $carrier, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT delivery_key, day, booked FROM {$this->table()} WHERE delivery_key LIKE ? AND day >= ? AND day <= ? AND booked > 0",
            [addcslashes($carrier, '%_\\') . '%', $from->format('Y-m-d'), $until->format('Y-m-d')],
        );
        $booked = [];
        foreach ($rows as $row) {
            if (\is_string($row['delivery_key']) && \is_string($row['day']) && is_numeric($row['booked'])) {
                $booked[substr($row['day'], 0, 10) . '|' . substr($row['delivery_key'], \strlen($carrier))] = (int) $row['booked'];
            }
        }

        return $booked;
    }

    private function table(): string
    {
        return $this->entityManager->getClassMetadata(DeliveryBooking::class)->getTableName();
    }
}
