<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http;

/** The addresses of the site itself, where an add-on's route, and a scripted one that declares no host, may send its caller. */
interface RedirectTargets
{
    /** The URL made safe to send, when it is a path of the site or an address on one of its own hosts; null otherwise. */
    public function sameSite(string $url): ?string;
}
