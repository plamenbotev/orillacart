<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Payment\Domain\Refund;
use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Payment\Domain\RefundStatus;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;

final readonly class DoctrineRefundRepository implements RefundRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function find(int $id, bool $lock = false): ?Refund
    {
        return $lock ? LockedReads::find($this->entityManager, Refund::class, $id) : $this->entityManager->find(Refund::class, $id);
    }

    public function findByProviderReference(string $gateway, string $reference, bool $lock = false): ?Refund
    {
        if (!$lock) {
            return $this->entityManager->getRepository(Refund::class)->findOneBy(['gateway' => $gateway, 'providerReference' => $reference]);
        }
        $query = $this->entityManager->createQueryBuilder()->select('r')->from(Refund::class, 'r')
            ->where('r.gateway = :gateway AND r.providerReference = :reference')
            ->setParameter('gateway', $gateway)->setParameter('reference', $reference)
            ->getQuery();

        return LockedReads::one($this->entityManager, Refund::class, $query);
    }

    public function ofOrder(int $orderId, bool $lock = false): array
    {
        if (!$lock) {
            /** @var list<Refund> */
            return $this->entityManager->getRepository(Refund::class)->findBy(['orderId' => $orderId], ['id' => 'ASC']);
        }
        $query = $this->entityManager->createQueryBuilder()->select('r')->from(Refund::class, 'r')
            ->where('r.orderId = :order')->setParameter('order', $orderId)
            ->orderBy('r.id', 'ASC')
            ->getQuery();

        return LockedReads::all($this->entityManager, Refund::class, $query);
    }

    public function unsettled(\DateTimeImmutable $sentBefore, int $limit): array
    {
        /** @var list<Refund> */
        return $this->entityManager->createQueryBuilder()->select('r')->from(Refund::class, 'r')
            ->where('r.status = :accepted OR (r.status = :pending AND r.createdAt <= :before)')
            ->setParameter('accepted', RefundStatus::Accepted)->setParameter('pending', RefundStatus::Pending)->setParameter('before', $sentBefore)
            // Never checked first (NULL sorts first ascending), then the longest ago.
            ->orderBy('r.checkedAt', 'ASC')->addOrderBy('r.id', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function save(Refund $refund): void
    {
        $this->entityManager->persist($refund);
        $this->entityManager->flush();
    }

    public function remove(Refund $refund): void
    {
        $this->entityManager->remove($refund);
        $this->entityManager->flush();
    }
}
