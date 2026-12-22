<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http;

/** The addresses of the site itself, where an add-on's route may send its caller and what an add-on gives the shop may lead. */
interface RedirectTargets
{
    /** The URL made safe to follow, when it is a path of the site or an address on one of its own hosts; null otherwise. */
    public function sameSite(string $url): ?string;
}
