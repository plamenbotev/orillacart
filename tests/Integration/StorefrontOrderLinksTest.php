<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Tests\Fixtures\Ordering\OrderLinksContract;

/** The links to an order as the site makes them, to the same contract as the tests' (FakeOrderLinksTest). */
final class StorefrontOrderLinksTest extends OrderLinksContract
{
    protected function links(): OrderLinks
    {
        return SiteWiring::get(OrderLinks::class);
    }
}
