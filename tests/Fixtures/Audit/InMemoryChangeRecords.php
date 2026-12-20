<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Audit;

use OrillaCart\Audit\Domain\ChangeRecord;
use OrillaCart\Audit\Domain\ChangeRecordRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * The change log in memory, as MySQL keeps it (PLAN 1160): an area's or a person's records newest first, the areas
 * by name as its _ci collation orders and tells them apart, the old ones taken away, and, given the shop's
 * transactions, a write outside one refused.
 */
final class InMemoryChangeRecords implements ChangeRecordRepository
{
    use WrittenInTransactions;

    /** @var list<ChangeRecord> */
    public array $records = [];
    private int $next = 1;

    public function save(ChangeRecord $record): void
    {
        $this->written('A change record');
        MappedKeys::refuseTooLong($record);
        new \ReflectionProperty(ChangeRecord::class, 'id')->setValue($record, $this->next++);
        $this->records[] = $record;
    }

    public function search(?string $area, ?int $userId, int $offset, int $limit): array
    {
        $found = array_values(array_filter($this->records, static fn(ChangeRecord $record): bool => ($area === null || MappedKeys::same($record->area(), $area)) && ($userId === null || $record->userId() === $userId)));
        usort($found, static fn(ChangeRecord $a, ChangeRecord $b): int => [$b->madeAt(), $b->id()] <=> [$a->madeAt(), $a->id()]);

        return [\array_slice($found, $offset, $limit), \count($found)];
    }

    public function areas(): array
    {
        $areas = [];
        foreach ($this->records as $record) {
            if (array_filter($areas, static fn(string $area): bool => MappedKeys::same($area, $record->area())) === []) {
                $areas[] = $record->area();
            }
        }
        usort($areas, MappedKeys::order(...));

        return $areas;
    }

    public function replaceValues(array $paths, ?string $mention, array $values): int
    {
        $this->written('A change record');
        $mention = $mention === null ? '' : trim($mention);
        $changed = 0;
        foreach ($this->records as $record) {
            $below = array_filter($paths, static fn(string $path): bool => $record->path() === $path || str_starts_with($record->path(), "{$path}/"));
            if ($below !== [] || ($mention !== '' && ChangeRecord::mentions($record->values(), $mention))) {
                new \ReflectionProperty(ChangeRecord::class, 'values')->setValue($record, $values);
                ++$changed;
            }
        }

        return $changed;
    }

    public function removeOlderThan(\DateTimeImmutable $before): int
    {
        $this->written('A change record');
        $kept = array_values(array_filter($this->records, static fn(ChangeRecord $record): bool => $record->madeAt() >= $before));
        $removed = \count($this->records) - \count($kept);
        $this->records = $kept;

        return $removed;
    }
}
