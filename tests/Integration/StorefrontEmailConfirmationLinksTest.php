<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Checkout\Application\EmailConfirmationLinks;
use OrillaCart\Tests\Fixtures\Checkout\EmailConfirmationLinksContract;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (FakeEmailConfirmationLinksTest). */
final class StorefrontEmailConfirmationLinksTest extends EmailConfirmationLinksContract
{
    protected function links(): EmailConfirmationLinks
    {
        return SiteWiring::get(EmailConfirmationLinks::class);
    }
}
