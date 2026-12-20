<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Returns;

use OrillaCart\Returns\Application\WithdrawalLinks;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of the link that opens an order's withdrawal does, the site's and the tests' alike (PLAN 1160):
 * one page, whole, with the link's token read back whole.
 */
abstract class WithdrawalLinksContract extends TestCase
{
    abstract protected function links(): WithdrawalLinks;

    public function testTheLinkIsTheWithdrawalPageWithItsTokenWhole(): void
    {
        $links = $this->links();

        ReadLink::assertCarries($links->url(ReadLink::AWKWARD), 'orillacart_withdrawal', ReadLink::AWKWARD);
        self::assertSame(ReadLink::page($links->url('one')), ReadLink::page($links->url('two')), 'one page for every token');
    }
}
