<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Domain\Consignment;
use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryConsignmentRepository implements ConsignmentRepository
{
    use WrittenInTransactions;

    /** @var array<int, Consignment> */
    public array $consignments = [];
    private int $nextId = 1;

    public function find(int $id): ?Consignment
    {
        return $this->consignments[$id] ?? null;
    }

    public function orderIdsNumbered(string $text, int $limit): array
    {
        $ids = [];
        foreach ($this->consignments as $consignment) {
            $numbers = [$consignment->number(), ...array_column($consignment->parcels(), 'number')];
            // As the column's _ci collation compares, past ASCII too (PLAN 1170).
            if (array_filter($numbers, static fn(string $number): bool => MappedKeys::contains($number, $text)) !== []) {
                $ids[$consignment->orderId()] = true;
            }
        }

        return \array_slice(array_keys($ids), 0, $limit);
    }

    public function forOrder(int $orderId): array
    {
        $found = array_values(array_filter($this->consignments, static fn(Consignment $consignment): bool => $consignment->orderId() === $orderId));
        // Oldest first, as the database orders them (PLAN 1160): by when booked, not as saved.
        usort($found, static fn(Consignment $a, Consignment $b): int => [$a->bookedAt(), $a->id()] <=> [$b->bookedAt(), $b->id()]);

        return $found;
    }

    public function open(int $limit): array
    {
        $open = array_values(array_filter($this->consignments, static fn(Consignment $consignment): bool => $consignment->status()->isOpen() && !$consignment->isSentByShop()));
        // The least recently checked first, as the database orders them (PLAN 1160).
        $checked = new \ReflectionProperty(Consignment::class, 'updatedAt');
        usort($open, static fn(Consignment $a, Consignment $b): int => [$checked->getValue($a), $a->id()] <=> [$checked->getValue($b), $b->id()]);

        return \array_slice($open, 0, $limit);
    }

    public function save(Consignment $consignment): void
    {
        MappedKeys::refuseTooLong($consignment);
        $this->written('A shipment');
        if (!\in_array($consignment, $this->consignments, true)) {
            $id = $this->nextId++;
            new \ReflectionProperty(Consignment::class, 'id')->setValue($consignment, $id);
            $this->consignments[$id] = $consignment;
        }
    }

    public function remove(Consignment $consignment): void
    {
        $this->written('A shipment');
        unset($this->consignments[$consignment->id()]);
    }
}
