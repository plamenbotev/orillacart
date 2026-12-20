<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

use OrillaCart\Tax\Domain\ExemptionStatus;
use OrillaCart\Tax\Domain\TaxExemption;
use OrillaCart\Tax\Domain\TaxExemptionRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

final class InMemoryTaxExemptionRepository implements TaxExemptionRepository
{
    use WrittenInTransactions;

    /** @var array<int, TaxExemption> */
    private array $exemptions = [];
    private int $nextId = 1;

    public function find(int $id): ?TaxExemption
    {
        return $this->exemptions[$id] ?? null;
    }

    public function ofCustomer(int $customerId): array
    {
        $found = array_values(array_filter($this->exemptions, static fn(TaxExemption $exemption): bool => $exemption->customerId() === $customerId));
        usort($found, static fn(TaxExemption $a, TaxExemption $b): int => $b->id() <=> $a->id());

        return $found;
    }

    public function save(TaxExemption $exemption): void
    {
        MappedKeys::refuseTooLong($exemption);
        $this->written('A tax exemption');
        $id = new \ReflectionProperty(TaxExemption::class, 'id');
        if ($id->getValue($exemption) === null) {
            $id->setValue($exemption, $this->nextId++);
        }
        $this->exemptions[$exemption->id()] = $exemption;
    }

    public function remove(TaxExemption $exemption): void
    {
        $this->written('A tax exemption');
        unset($this->exemptions[$exemption->id()]);
    }

    public function expiringBetween(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit): array
    {
        return \array_slice(array_values(array_filter($this->exemptions, static fn(TaxExemption $exemption): bool => $exemption->status() === ExemptionStatus::Approved && $exemption->remindedAt() === null
            && $exemption->expiresOn() !== null && $exemption->expiresOn()->format('Y-m-d') >= $from->format('Y-m-d') && $exemption->expiresOn()->format('Y-m-d') <= $to->format('Y-m-d'))), 0, $limit);
    }

    public function removeOfCustomer(int $customerId): void
    {
        $this->written('A tax exemption');
        foreach ($this->ofCustomer($customerId) as $exemption) {
            $this->remove($exemption);
        }
    }
}
