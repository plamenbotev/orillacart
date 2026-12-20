<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Search\Domain\SearchFilter;
use OrillaCart\Search\Domain\SearchFilterRepository;
use OrillaCart\Shared\Persistence\Doctrine\KeptForTheRequest;

/**
 * The shop's search filters, read once per request (a shop page's blocks ask for them several times); a save or a
 * removal reads them anew.
 */
final class DoctrineSearchFilterRepository implements SearchFilterRepository
{
    use KeptForTheRequest;

    private const string CACHE_KEY = 'search_filters';

    public function __construct(private readonly EntityManagerInterface $entityManager) {}

    public function all(): array
    {
        /** @var list<SearchFilter> */
        return $this->kept(fn(): mixed => $this->entityManager->createQueryBuilder()
            ->select('f')
            ->from(SearchFilter::class, 'f')
            ->orderBy('f.position')
            ->addOrderBy('f.label')
            ->getQuery()
            ->getResult());
    }

    public function find(int $id): ?SearchFilter
    {
        return $this->entityManager->find(SearchFilter::class, $id);
    }

    public function isKeyTaken(string $key, ?int $exceptId = null): bool
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('COUNT(f.id)')
            ->from(SearchFilter::class, 'f')
            ->where('f.filterKey = :key')
            ->setParameter('key', $key);
        if ($exceptId !== null) {
            $query->andWhere('f.id <> :id')->setParameter('id', $exceptId);
        }

        return (int) $query->getQuery()->getSingleScalarResult() > 0;
    }

    public function save(SearchFilter $filter): void
    {
        $this->entityManager->persist($filter);
        $this->entityManager->flush();
        $this->forget();
    }

    public function remove(SearchFilter $filter): void
    {
        $this->entityManager->remove($filter);
        $this->entityManager->flush();
        $this->forget();
    }
}
