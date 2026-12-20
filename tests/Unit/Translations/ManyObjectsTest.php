<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Translations;

use OrillaCart\Tests\Fixtures\Translations\ManyObjects;
use OrillaCart\Tests\Fixtures\Translations\PagesItsIdsContract;
use OrillaCart\Translations\Application\PagesItsIds;

/** The tests' source of many objects, to the same contract as the catalogue's (ProductAttributePackagesPagesTest). */
final class ManyObjectsTest extends PagesItsIdsContract
{
    /** @var list<int> */
    private array $ids = [];

    protected function pages(): PagesItsIds
    {
        return new ManyObjects('product', $this->ids);
    }

    protected function objects(int $count): array
    {
        $ids = range(101, 100 + $count);
        // Made in no order of their ids.
        $this->ids = array_reverse($ids);

        return $ids;
    }
}
