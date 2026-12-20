<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Ordering;

use OrillaCart\Ordering\Application\OrderLookup;
use OrillaCart\Ordering\Application\OrderLookups;
use OrillaCart\Ordering\Domain\OrderSearch;
use PHPUnit\Framework\TestCase;

/**
 * What the order search's lookups and marks are, the site's and the tests' shop's alike (PLAN 1160): the same areas'
 * marks (a test shop that left one out would search orders as no shop does), each a list of orders; no mark of
 * another name; text too short finds nothing; and no add-on's filter takes the id of the shop's own.
 */
abstract class OrderLookupsContract extends TestCase
{
    abstract protected function lookups(): OrderLookups;

    public function testTheShopsMarksAreTheAreasOwnEachAListOfOrders(): void
    {
        $lookups = $this->lookups();
        $marks = $lookups->marks();
        ksort($marks);

        self::assertSame(['coupon', 'return'], array_keys($marks), 'the coupons\' and the returns\'');
        foreach (array_keys($marks) as $key) {
            $marked = $lookups->marked($key);
            self::assertIsList($marked);
            self::assertContainsOnlyInt($marked);
        }
        self::assertNull($lookups->marked('no_such_mark'));
    }

    public function testTextTooShortOrFoundNowhereFindsNoOrder(): void
    {
        $lookups = $this->lookups();

        self::assertSame([], $lookups->ordersMatching(str_repeat('7', OrderLookup::MIN_LENGTH - 1)), 'too short');
        self::assertSame([], $lookups->ordersMatching('zq-contract-' . bin2hex(random_bytes(6))), 'found nowhere');
    }

    public function testNoAddOnsFilterTakesTheIdOfTheShopsOwn(): void
    {
        $lookups = $this->lookups();
        $own = [...array_keys($lookups->marks()), ...OrderSearch::FACTS];

        self::assertSame([], array_values(array_intersect(array_keys($lookups->addOnFilters()), $own)));
    }
}
