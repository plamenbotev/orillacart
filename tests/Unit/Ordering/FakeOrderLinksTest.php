<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Ordering;

use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Tests\Fixtures\Ordering\FakeOrderLinks;
use OrillaCart\Tests\Fixtures\Ordering\OrderLinksContract;

/** The tests' links to an order, to the same contract as the site's (StorefrontOrderLinksTest). */
final class FakeOrderLinksTest extends OrderLinksContract
{
    protected function links(): OrderLinks
    {
        return new FakeOrderLinks();
    }
}
