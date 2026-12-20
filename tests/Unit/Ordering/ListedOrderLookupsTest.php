<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Application\OrderLookups;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Ordering\OrderLookupsContract;

/** The test shop's order lookups, to the same contract as the site's (TaggedOrderLookupsTest). */
final class ListedOrderLookupsTest extends OrderLookupsContract
{
    protected function lookups(): OrderLookups
    {
        return new TestShop()->orderLookups;
    }
}
