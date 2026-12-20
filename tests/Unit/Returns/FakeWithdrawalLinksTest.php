<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Returns\Application\WithdrawalLinks;
use OrillaCart\Tests\Fixtures\Returns\FakeWithdrawalLinks;
use OrillaCart\Tests\Fixtures\Returns\WithdrawalLinksContract;

/** The tests' side, to the same contract as the site's (StorefrontWithdrawalLinksTest). */
final class FakeWithdrawalLinksTest extends WithdrawalLinksContract
{
    protected function links(): WithdrawalLinks
    {
        return new FakeWithdrawalLinks();
    }
}
