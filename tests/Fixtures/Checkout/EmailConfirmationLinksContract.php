<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Checkout\Application\EmailConfirmationLinks;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of the link that confirms a guest's email does, the site's and the tests' alike (PLAN 1160): the
 * checkout page, whole, with the link's token read back whole.
 */
abstract class EmailConfirmationLinksContract extends TestCase
{
    abstract protected function links(): EmailConfirmationLinks;

    public function testTheLinkIsTheCheckoutPageWithItsTokenWhole(): void
    {
        $links = $this->links();

        ReadLink::assertCarries($links->url(ReadLink::AWKWARD), 'orillacart_email', ReadLink::AWKWARD);
        self::assertSame(ReadLink::page($links->url('one')), ReadLink::page($links->url('two')), 'one page for every token');
    }
}
