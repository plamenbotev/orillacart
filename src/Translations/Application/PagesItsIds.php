<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

/**
 * A source of packages with many objects (a catalogue's products): its ids a page at a time, in the order of their
 * ids, so the sync goes on from the last id it did instead of walking those before it again (PLAN 1098).
 */
interface PagesItsIds
{
    /**
     * @return list<int> at most $limit ids, each above $after, in order
     */
    public function idsAfter(int $after, int $limit): array;
}
