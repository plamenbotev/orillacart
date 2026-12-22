<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** What the user who sent this request may do: a key held to a role may do what that role does. */
interface CallerRights
{
    /** @param string $capability WordPress's, or one of the shop's rights */
    public function holds(string $capability): bool;
}
