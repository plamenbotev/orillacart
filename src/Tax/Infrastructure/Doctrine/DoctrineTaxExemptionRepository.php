<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Tax\Domain\ExemptionStatus;
use OrillaCart\Tax\Domain\TaxExemption;
use OrillaCart\Tax\Domain\TaxExemptionRepository;

final readonly class DoctrineTaxExemptionRepository implements TaxExemptionRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    public function find(int $id): ?TaxExemption
    {
        return $this->entityManager->find(TaxExemption::class, $id);
    }

    public function ofCustomer(int $customerId): array
    {
        /** @var list<TaxExemption> */
        return $this->entityManager->getRepository(TaxExemption::class)->findBy(['customerId' => $customerId], ['id' => 'DESC']);
    }

    public function save(TaxExemption $exemption): void
    {
        $this->entityManager->persist($exemption);
        $this->entityManager->flush();
    }

    public function remove(TaxExemption $exemption): void
    {
        $this->entityManager->remove($exemption);
        $this->entityManager->flush();
    }

    public function expiringBetween(\DateTimeImmutable $from, \DateTimeImmutable $to, int $limit): array
    {
        /** @var list<TaxExemption> */
        return $this->entityManager->createQueryBuilder()->select('e')->from(TaxExemption::class, 'e')
            ->where('e.status = :approved AND e.remindedAt IS NULL AND e.expiresOn BETWEEN :from AND :to')
            ->setParameter('approved', ExemptionStatus::Approved->value)
            ->setParameter('from', $from->format('Y-m-d'))
            ->setParameter('to', $to->format('Y-m-d'))
            ->orderBy('e.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function removeOfCustomer(int $customerId): void
    {
        $this->entityManager->createQueryBuilder()->delete(TaxExemption::class, 'e')
            ->where('e.customerId = :customer')
            ->setParameter('customer', $customerId)
            ->getQuery()
            ->execute();
        $this->loaded->reread(TaxExemption::class);
    }
}
