<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Translations\Application\PagesItsIds;
use PHPUnit\Framework\TestCase;

/**
 * What every source of many objects does, the catalogue's and the tests' alike (PLAN 1160): its ids a page at a
 * time, each above the one asked after, in the order of their ids, no more than asked for.
 */
abstract class PagesItsIdsContract extends TestCase
{
    abstract protected function pages(): PagesItsIds;

    /**
     * Makes objects of the source, made in no order of their ids, with no other object's id between theirs.
     *
     * @return list<int> their ids, rising
     */
    abstract protected function objects(int $count): array;

    public function testItsIdsComeAPageAtATimeInTheOrderOfTheIds(): void
    {
        [$first, $second, $third, $fourth] = $this->objects(4);
        $pages = $this->pages();

        self::assertSame([$first, $second], $pages->idsAfter($first - 1, 2));
        self::assertSame([$third, $fourth], \array_slice($pages->idsAfter($second, 2), 0, 2), 'the next page, after the last id of the one before');
        self::assertSame([$second, $third, $fourth], \array_slice($pages->idsAfter($first, 10), 0, 3));
        self::assertCount(1, $pages->idsAfter($first - 1, 1), 'no more than asked for');
        foreach ($pages->idsAfter($fourth, 10) as $id) {
            self::assertGreaterThan($fourth, $id, 'each above the one asked after');
        }
    }
}
