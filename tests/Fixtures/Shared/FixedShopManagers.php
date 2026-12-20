<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Users\ShopManagers;

/**
 * The shop's staff of a test: the managers listed hold every right, unless $rights names what one holds; what a user
 * holds gives what it gives in effect, as WordPress's does through the shop's rights (Capability::held()).
 */
final class FixedShopManagers implements ShopManagers
{
    /**
     * @param list<int>               $managers
     * @param array<int, list<string>> $rights   what each holds outright
     */
    public function __construct(public array $managers = [7], public array $rights = []) {}

    public function manages(int $userId): bool
    {
        return isset($this->rights[$userId]) ? $this->holds($userId, Capability::STAFF) : \in_array($userId, $this->managers, true);
    }

    public function holds(int $userId, string $right): bool
    {
        if (!isset($this->rights[$userId])) {
            return \in_array($userId, $this->managers, true);
        }

        return \in_array($right, [...$this->rights[$userId], ...Capability::held($this->rights[$userId])], true);
    }
}
