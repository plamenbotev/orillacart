<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Shipping\Domain\ShippingRate;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * Keeps carriers in memory and numbers carriers and rates on save, as the database does.
 */
final class InMemoryCarrierRepository implements CarrierRepository
{
    use WrittenInTransactions;

    /** @var array<int, Carrier> */
    private array $carriers = [];
    private int $nextCarrierId = 1;
    private int $nextRateId = 1;

    public function all(): array
    {
        $carriers = array_values($this->carriers);
        // By place, then by name as MySQL's collation orders it (PLAN 1160).
        usort($carriers, static fn(Carrier $a, Carrier $b): int => [$a->position(), MappedKeys::order($a->name(), $b->name()), $a->id()] <=> [$b->position(), 0, $b->id()]);

        return $carriers;
    }

    public function find(int $id): ?Carrier
    {
        return $this->carriers[$id] ?? null;
    }

    public function save(Carrier $carrier): void
    {
        MappedKeys::refuseTooLong($carrier);
        $this->written('A carrier');
        $id = new \ReflectionProperty(Carrier::class, 'id');
        if ($id->getValue($carrier) === null) {
            $id->setValue($carrier, $this->nextCarrierId++);
        }
        $rateId = new \ReflectionProperty(ShippingRate::class, 'id');
        foreach ($carrier->rates() as $rate) {
            if (!$rate->isSaved()) {
                $rateId->setValue($rate, $this->nextRateId++);
            }
        }
        $this->carriers[$carrier->id()] = $carrier;
    }

    public function remove(Carrier $carrier): void
    {
        $this->written('A carrier');
        unset($this->carriers[$carrier->id()]);
    }
}
