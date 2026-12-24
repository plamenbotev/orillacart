<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

/** Where the shop itself is: the hosts its pages and its pictures are on. */
interface OwnSites
{
    /** The address of the site's first page, which an address without a host is read against. */
    public function home(): string;

    /** @param string $host in lower case, as a browser reads it */
    public function has(string $host): bool;
}
