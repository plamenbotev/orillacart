<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\View;

use OrillaCart\Shared\View\OwnSites;
use PHPUnit\Framework\TestCase;
use Uri\WhatWg\Url;

/** What everyone who knows the shop's own hosts says, the site's and the tests' alike (PLAN 1381). */
abstract class OwnSitesContract extends TestCase
{
    abstract protected function own(): OwnSites;

    public function testTheHomeIsAWholeAddressOfTheShopsOwnAndAnotherSiteIsNot(): void
    {
        $own = $this->own();
        $home = Url::parse($own->home());

        self::assertNotNull($home);
        self::assertTrue($own->has(strtolower((string) $home->getAsciiHost())));
        foreach (['evil.example', 'evil.' . $home->getAsciiHost(), $home->getAsciiHost() . '.evil.example', ''] as $other) {
            self::assertFalse($own->has($other), $other);
        }
    }
}
