<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Newsletter;

use OrillaCart\Newsletter\Application\ConfirmLinks;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What every maker of the link that confirms a newsletter sign-up does, the site's and the tests' alike (PLAN 1160):
 * the email as the list keeps it (trimmed, in small letters), read back whole, with the day the link was made and
 * its signature; an email written another way gets the same link.
 */
abstract class ConfirmLinksContract extends TestCase
{
    abstract protected function links(): ConfirmLinks;

    public function testTheLinkCarriesTheEmailAsTheListKeepsItSigned(): void
    {
        $links = $this->links();
        $url = $links->for(' Ada+News@Example.com ');

        ReadLink::assertCarries($url, 'orillacart_confirm_newsletter', 'ada+news@example.com');
        self::assertMatchesRegularExpression('/^\d{1,6}$/', ReadLink::value($url, 'day') ?? '', 'the day it was made');
        self::assertNotSame('', ReadLink::value($url, 'sig') ?? '', 'signed');
        self::assertSame($url, $links->for('ada+news@example.com'), 'the same link for the same email');
    }
}
