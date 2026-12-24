<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Application\Site;
use OrillaCart\Tests\Fixtures\Platform\ReadLink;
use PHPUnit\Framework\TestCase;

/**
 * What the site as emails name it answers, the site's and the tests' alike (PLAN 1160): a name, an email to reach
 * its owner, its whole address; a product's page, none for a product gone; a user's email, none for one that is not.
 */
abstract class SiteContract extends TestCase
{
    /** An id no user has. */
    private const int NO_USER = 987654321;

    abstract protected function site(): Site;

    /** A product the site has. */
    abstract protected function product(): int;

    /** A product that was and is gone. */
    abstract protected function goneProduct(): int;

    /** A picture in the site's media library. */
    abstract protected function picture(): int;

    /** @return array{int, string} a user the site has, with their email */
    abstract protected function user(): array;

    public function testTheSiteHasANameAnOwnersEmailAndItsWholeAddress(): void
    {
        $site = $this->site();

        self::assertNotSame('', trim($site->name()));
        self::assertNotFalse(filter_var($site->adminEmail(), \FILTER_VALIDATE_EMAIL), 'an email');
        ReadLink::assertWhole($site->url());
        self::assertStringEndsWith('/', ReadLink::page($site->url()), 'the front page');
    }

    public function testAProductHasAPageAndOneGoneHasNone(): void
    {
        $site = $this->site();
        $url = $site->productUrl($this->product());

        self::assertIsString($url);
        ReadLink::assertWhole($url);
        self::assertNull($site->productUrl($this->goneProduct()));
    }

    public function testAPictureHasAnAddressAndOneThatIsNotHasNone(): void
    {
        $site = $this->site();
        $url = $site->imageUrl($this->picture());

        self::assertIsString($url);
        ReadLink::assertWhole($url);
        self::assertNull($site->imageUrl($this->goneProduct()));
    }

    public function testAUserHasTheirEmailAndOneThatIsNotHasNone(): void
    {
        [$id, $email] = $this->user();
        $site = $this->site();

        self::assertSame($email, $site->userEmail($id));
        self::assertNull($site->userEmail(self::NO_USER));
    }
}
