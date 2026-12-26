<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCartExtensions\Packages\Application\RedirectTargets;

/** A shop at shop.example: its own addresses are a path there and the whole of it. */
final class ShopTargets implements RedirectTargets
{
    public function sameSite(string $url): ?string
    {
        // As WordPress cleans an address before it looks at its site.
        $url = str_replace('\\', '', $url);

        return str_starts_with($url, '/') && !str_starts_with($url, '//') || (str_starts_with($url, 'https://') && parse_url($url, \PHP_URL_HOST) === 'shop.example') ? $url : null;
    }

    public function isOwnHost(string $host): bool
    {
        return $host === 'shop.example';
    }
}
