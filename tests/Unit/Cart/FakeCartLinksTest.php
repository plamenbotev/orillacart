<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Application\CartLinks;
use OrillaCart\Tests\Fixtures\Cart\CartLinksContract;
use OrillaCart\Tests\Fixtures\Cart\FakeCartLinks;

/** The tests' side, to the same contract as the site's (CartFromReminderLinksTest). */
final class FakeCartLinksTest extends CartLinksContract
{
    protected function links(): CartLinks
    {
        return new FakeCartLinks();
    }
}
