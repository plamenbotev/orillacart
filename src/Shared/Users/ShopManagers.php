<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Users;

/**
 * Who works in the shop now, and with which rights: what was set up in someone's name (a webhook, an API key)
 * stops when they no longer hold the right it needs.
 */
interface ShopManagers
{
    /** Whether the user exists and is one of the shop's staff on this site, whatever their role. */
    public function manages(int $userId): bool;

    /** Whether the user exists and holds the right (a Capability) on this site. */
    public function holds(int $userId, string $right): bool;
}
