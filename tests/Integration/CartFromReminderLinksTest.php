<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Application\CartLinks;
use OrillaCart\Tests\Fixtures\Cart\CartLinksContract;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (FakeCartLinksTest). */
final class CartFromReminderLinksTest extends CartLinksContract
{
    protected function links(): CartLinks
    {
        return SiteWiring::get(CartLinks::class);
    }
}
