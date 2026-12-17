<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Users\ShopManagers;

final class FixedShopManagers implements ShopManagers
{
    /**
     * @param list<int>               $managers
     * @param array<int, list<string>> $rights
     */
    public function __construct(public array $managers = [7], public array $rights = []) {}

    public function manages(int $userId): bool
    {
        return \in_array($userId, $this->managers, true);
    }

    /** A manager here holds every right, unless $rights names what each holds. */
    public function holds(int $userId, string $right): bool
    {
        return $this->manages($userId) && (!isset($this->rights[$userId]) || \in_array($right, $this->rights[$userId], true));
    }
}
