<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Returns\Domain\ItemReturn;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Returns\Domain\ReturnStatus;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;

final readonly class DoctrineReturnRepository implements ReturnRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function find(int $id, bool $lock = false): ?ItemReturn
    {
        return $lock ? LockedReads::find($this->entityManager, ItemReturn::class, $id) : $this->entityManager->find(ItemReturn::class, $id);
    }

    public function orderIds(): array
    {
        // Returns still open: one refused or refunded is done with.
        $ids = $this->entityManager->createQueryBuilder()->select('DISTINCT r.orderId')->from(ItemReturn::class, 'r')
            ->where('r.status IN (:open)')->setParameter('open', array_filter(ReturnStatus::cases(), static fn(ReturnStatus $status): bool => $status->holdsItems()))
            ->getQuery()->getSingleColumnResult();

        return array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
    }

    public function forOrder(int $orderId, bool $lock = false): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('r')
            ->from(ItemReturn::class, 'r')
            ->where('r.orderId = :order')
            ->setParameter('order', $orderId)
            ->orderBy('r.requestedAt')
            ->addOrderBy('r.id')
            ->getQuery();
        if ($lock) {
            return LockedReads::all($this->entityManager, ItemReturn::class, $query);
        }

        /** @var list<ItemReturn> */
        return $query->getResult();
    }

    public function refunding(int $orderId): bool
    {
        return $this->entityManager->createQuery('SELECT r.id FROM ' . ItemReturn::class . ' r WHERE r.orderId = :order AND r.status = :status')
            ->setParameter('order', $orderId)->setParameter('status', ReturnStatus::Refunding)->setMaxResults(1)
            ->getSingleColumnResult() !== [];
    }

    public function save(ItemReturn $return): void
    {
        $this->entityManager->persist($return);
        $this->entityManager->flush();
    }
}
