<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** The addresses of the site itself, where a scripted route may send its caller without declaring a host. */
interface RedirectTargets
{
    /** The URL made safe to send, when it is a path of the site or an address on one of its own hosts; null otherwise. */
    public function sameSite(string $url): ?string;

    /** Whether the site or its admin is on the host: a page of it has the visitor's sign-in. */
    public function isOwnHost(string $host): bool;
}
