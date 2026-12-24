<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\Site;
use OrillaCart\Tests\Fixtures\Notifications\FakeSite;
use OrillaCart\Tests\Fixtures\Notifications\SiteContract;

/** The tests' site, to the same contract as the site's (WordPressSiteTest). */
final class FakeSiteTest extends SiteContract
{
    private FakeSite $site;

    protected function setUp(): void
    {
        $this->site = new FakeSite();
    }

    protected function site(): Site
    {
        return $this->site;
    }

    protected function product(): int
    {
        return 12;
    }

    protected function goneProduct(): int
    {
        $this->site->gone[] = 13;

        return 13;
    }

    protected function picture(): int
    {
        return 5;
    }

    protected function user(): array
    {
        return [7, 'manager@shop.test'];
    }
}
