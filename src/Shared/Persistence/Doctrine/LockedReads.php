<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * The one way a repository reads a record to change it under its lock (design 79, PLAN 1070): locked at the first
 * read. Read first and locked after, MySQL had fixed what the transaction reads at that first read, before the lock
 * was waited for: what was loaded after the wait (an order's notes and lines) was then as it was before the other's
 * change, and a change was made from it. A copy loaded earlier in the request is read again under the lock, with
 * what it owns (cascade refresh): Doctrine's locked find() reads its row alone. `LockOnFirstReadTest` refuses a
 * lock taken any other way.
 */
final class LockedReads
{
    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    public static function find(EntityManagerInterface $entityManager, string $class, mixed $id): ?object
    {
        $loaded = $entityManager->getUnitOfWork()->tryGetById($id, $entityManager->getClassMetadata($class)->rootEntityName) !== false;
        $found = $entityManager->find($class, $id, LockMode::PESSIMISTIC_WRITE);
        if ($found !== null && $loaded) {
            $entityManager->refresh($found, LockMode::PESSIMISTIC_WRITE);
        }

        return $found;
    }

    /**
     * The records the query finds, locked as it reads them, in its order (an order the same for every request, so
     * two take their locks in the same order); a copy loaded earlier is read again under the lock.
     *
     * @template T of object
     *
     * @param class-string<T>          $class what the query selects
     * @param Query<mixed, mixed>     $query
     *
     * @return list<T>
     */
    public static function all(EntityManagerInterface $entityManager, string $class, Query $query): array
    {
        $result = $query->setLockMode(LockMode::PESSIMISTIC_WRITE)->setHint(Query::HINT_REFRESH, true)->getResult();
        $found = array_values(array_filter(\is_array($result) ? $result : [], static fn(mixed $row): bool => $row instanceof $class));
        if (self::ownsWhatItRefreshes($entityManager, $class)) {
            foreach ($found as $record) {
                // The query read the record's row again (HINT_REFRESH), not what it owns.
                $entityManager->refresh($record, LockMode::PESSIMISTIC_WRITE);
            }
        }

        return $found;
    }

    /**
     * @template T of object
     *
     * @param class-string<T>          $class what the query selects
     * @param Query<mixed, mixed>     $query
     *
     * @return T|null
     */
    public static function one(EntityManagerInterface $entityManager, string $class, Query $query): ?object
    {
        return self::all($entityManager, $class, $query->setMaxResults(1))[0] ?? null;
    }

    /** @param class-string $class */
    private static function ownsWhatItRefreshes(EntityManagerInterface $entityManager, string $class): bool
    {
        foreach ($entityManager->getClassMetadata($class)->associationMappings as $association) {
            if ($association->isCascadeRefresh()) {
                return true;
            }
        }

        return false;
    }
}
