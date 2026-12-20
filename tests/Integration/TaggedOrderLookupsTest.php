<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Ordering\Application\OrderLookups;
use OrillaCart\Tests\Fixtures\Ordering\OrderLookupsContract;

/** The order lookups as config/services.php gathers them, to the same contract as the test shop's (ListedOrderLookupsTest). */
final class TaggedOrderLookupsTest extends OrderLookupsContract
{
    protected function lookups(): OrderLookups
    {
        return SiteWiring::get(OrderLookups::class);
    }
}
