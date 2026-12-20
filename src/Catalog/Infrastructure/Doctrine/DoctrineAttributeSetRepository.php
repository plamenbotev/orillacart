<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\AttributeSetRepository;

final readonly class DoctrineAttributeSetRepository implements AttributeSetRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<AttributeSet> */
        return $this->entityManager->createQueryBuilder()
            ->select('s', 'a', 'o')
            ->from(AttributeSet::class, 's')
            ->leftJoin('s.attributes', 'a')
            ->leftJoin('a.options', 'o')
            ->orderBy('s.name')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult();
    }

    public function slice(int $offset, int $limit): array
    {
        // The ids of the part first: a limit on the joined rows would cut a set's attributes off.
        $ids = $this->entityManager->createQueryBuilder()
            ->select('s.id')
            ->from(AttributeSet::class, 's')
            ->orderBy('s.name')
            ->addOrderBy('s.id')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, $limit))
            ->getQuery()
            ->getSingleColumnResult();
        $ids = array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
        if ($ids === []) {
            return [];
        }

        /** @var list<AttributeSet> */
        return $this->entityManager->createQueryBuilder()
            ->select('s', 'a', 'o')
            ->from(AttributeSet::class, 's')
            ->leftJoin('s.attributes', 'a')
            ->leftJoin('a.options', 'o')
            ->where('s.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->orderBy('s.name')
            ->addOrderBy('s.id')
            ->getQuery()
            ->getResult();
    }

    public function find(int $id): ?AttributeSet
    {
        return $this->entityManager->find(AttributeSet::class, $id);
    }

    public function save(AttributeSet $set): void
    {
        $this->entityManager->persist($set);
        $this->entityManager->flush();
    }

    public function remove(AttributeSet $set): void
    {
        $this->entityManager->remove($set);
        $this->entityManager->flush();
    }
}
