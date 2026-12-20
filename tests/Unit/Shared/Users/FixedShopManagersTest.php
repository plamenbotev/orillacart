<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Users;

use OrillaCart\Shared\Users\ShopManagers;
use OrillaCart\Tests\Fixtures\Shared\FixedShopManagers;
use OrillaCart\Tests\Fixtures\Shared\ShopManagersContract;

/** The tests' shop staff, to the same contract as WordPress's (WordPressShopManagersTest). */
final class FixedShopManagersTest extends ShopManagersContract
{
    /** @var array<int, list<string>> */
    private array $rights = [];

    protected function shopManagers(): ShopManagers
    {
        return new FixedShopManagers([], $this->rights);
    }

    protected function user(array $capabilities): int
    {
        $id = 100 + \count($this->rights);
        $this->rights[$id] = $capabilities;

        return $id;
    }

    protected function gone(): int
    {
        return 99;
    }
}
