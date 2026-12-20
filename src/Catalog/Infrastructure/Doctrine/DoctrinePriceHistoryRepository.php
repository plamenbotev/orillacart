<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Domain\PriceHistoryRepository;
use OrillaCart\Catalog\Domain\PricePoint;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\LoadedEntities;

final readonly class DoctrinePriceHistoryRepository implements PriceHistoryRepository
{
    public function __construct(private EntityManagerInterface $entityManager, private LoadedEntities $loaded) {}

    public function latest(array $items): array
    {
        if ($items === []) {
            return [];
        }
        /** @var list<PricePoint> $points */
        $points = $this->entityManager->createQuery('SELECT p FROM ' . PricePoint::class . ' p WHERE p.item IN (:items) AND p.recordedAt = (SELECT MAX(q.recordedAt) FROM ' . PricePoint::class . ' q WHERE q.item = p.item) ORDER BY p.id')
            ->setParameter('items', $items)
            ->getResult();
        $latest = [];
        foreach ($points as $point) {
            $latest[$point->item()] = $point;
        }

        return $latest;
    }

    public function since(array $items, \DateTimeImmutable $since): array
    {
        if ($items === []) {
            return [];
        }
        /** @var list<PricePoint> */
        return $this->entityManager->createQuery('SELECT p FROM ' . PricePoint::class . ' p WHERE p.item IN (:items) AND (p.recordedAt >= :since OR p.recordedAt = (SELECT MAX(q.recordedAt) FROM ' . PricePoint::class . ' q WHERE q.item = p.item AND q.recordedAt < :since)) ORDER BY p.item, p.recordedAt, p.id')
            ->setParameter('items', $items)
            ->setParameter('since', $since)
            ->getResult();
    }

    public function add(array $points): void
    {
        if ($points === []) {
            return;
        }
        foreach ($points as $point) {
            $this->entityManager->persist($point);
        }
        $this->entityManager->flush();
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        // Each item's latest point stays whatever its age: it is the price in effect, which the 30 days before a
        // later price are measured against. A derived table, as MySQL takes no subquery on the table it deletes from.
        $table = $this->entityManager->getClassMetadata(PricePoint::class)->getTableName();
        $gone = $this->entityManager->getConnection()->executeStatement(
            "DELETE p FROM {$table} p JOIN (SELECT item, MAX(recorded_at) AS latest FROM {$table} GROUP BY item) l ON l.item = p.item WHERE p.recorded_at < ? AND p.recorded_at < l.latest",
            [UtcDateTimeType::text($before)],
        );
        // The statement went past what this request loaded: a point it deleted is not found again (PLAN 1184).
        $this->loaded->reread(PricePoint::class);

        return (int) $gone;
    }

    public function forget(array $items): void
    {
        if ($items !== []) {
            $this->entityManager->createQuery('DELETE FROM ' . PricePoint::class . ' p WHERE p.item IN (:items)')->setParameter('items', $items)->execute();
            $this->loaded->reread(PricePoint::class);
        }
    }
}
