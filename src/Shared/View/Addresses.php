<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

use Uri\WhatWg\Url;

/**
 * Where what an add-on shows may lead and load from: the shop's own site, and the sites somebody agreed to for that
 * add-on. The one owner of that rule, for the HTML of a page and the parts of an email.
 */
final readonly class Addresses
{
    /** @param \Closure(): list<string> $others the hosts agreed to: asked only of an address that is not the shop's */
    public function __construct(private OwnSites $own, private \Closure $others) {}

    /** Whether the address, read as a browser reads it on a page of the shop, is of the web and on one of the sites. */
    public function allows(string $address): bool
    {
        $home = Url::parse($this->own->home());
        $url = $home === null ? Url::parse($address) : Url::parse($address, $home);
        if ($url === null || !\in_array($url->getScheme(), ['http', 'https'], true)) {
            return false;
        }
        $host = strtolower((string) $url->getAsciiHost());

        return $host !== '' && ($host === strtolower((string) $home?->getAsciiHost()) || $this->own->has($host) || \in_array($host, array_map(strtolower(...), ($this->others)()), true));
    }
}
