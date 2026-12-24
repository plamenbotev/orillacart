<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\View;

use OrillaCart\Shared\View\OwnSites;

/** A shop at shop.test, its pictures at cdn.shop.test. */
final class FakeOwnSites implements OwnSites
{
    public function home(): string
    {
        return 'https://shop.test/';
    }

    public function has(string $host): bool
    {
        return \in_array($host, ['shop.test', 'cdn.shop.test'], true);
    }
}
