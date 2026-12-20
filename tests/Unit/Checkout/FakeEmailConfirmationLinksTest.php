<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Checkout\Application\EmailConfirmationLinks;
use OrillaCart\Tests\Fixtures\Checkout\EmailConfirmationLinksContract;
use OrillaCart\Tests\Fixtures\Checkout\FakeEmailConfirmationLinks;

/** The tests' side, to the same contract as the site's (StorefrontEmailConfirmationLinksTest). */
final class FakeEmailConfirmationLinksTest extends EmailConfirmationLinksContract
{
    protected function links(): EmailConfirmationLinks
    {
        return new FakeEmailConfirmationLinks();
    }
}
