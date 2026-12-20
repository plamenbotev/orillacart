<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Returns\Application\WithdrawalLinks;
use OrillaCart\Tests\Fixtures\Returns\WithdrawalLinksContract;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (FakeWithdrawalLinksTest). */
final class StorefrontWithdrawalLinksTest extends WithdrawalLinksContract
{
    protected function links(): WithdrawalLinks
    {
        return SiteWiring::get(WithdrawalLinks::class);
    }
}
