<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Translations\Application\PagesItsIds;

/** A source of many objects, a catalogue's: it pages its ids, and keeps the pages it was asked for. */
final class ManyObjects extends FewObjects implements PagesItsIds
{
    /** @var list<array{int, int}> after which id, and how many */
    public array $asked = [];

    public function ids(): iterable
    {
        throw new \LogicException('Walked from the start: a source of many objects is read a page at a time.');
    }

    public function idsAfter(int $after, int $limit): array
    {
        $this->asked[] = [$after, $limit];

        return \array_slice(array_values(array_filter($this->ids, static fn(int $id): bool => $id > $after)), 0, $limit);
    }
}
