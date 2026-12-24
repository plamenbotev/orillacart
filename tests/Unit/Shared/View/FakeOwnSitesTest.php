<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\View;

use OrillaCart\Shared\View\OwnSites;
use OrillaCart\Tests\Fixtures\View\FakeOwnSites;
use OrillaCart\Tests\Fixtures\View\OwnSitesContract;

/** The tests' side, to the same contract as the site's (WordPressOwnSitesTest). */
final class FakeOwnSitesTest extends OwnSitesContract
{
    protected function own(): OwnSites
    {
        return new FakeOwnSites();
    }
}
