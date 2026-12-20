<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\WordPressShopManagers;
use OrillaCart\Shared\Users\ShopManagers;
use OrillaCart\Tests\Fixtures\Shared\ShopManagersContract;

/** The shop's staff as WordPress knows them, to the same contract as the tests' (FixedShopManagersTest). */
final class WordPressShopManagersTest extends ShopManagersContract
{
    use ContractUsers;

    protected function tearDown(): void
    {
        $this->deleteUsers();
    }

    protected function shopManagers(): ShopManagers
    {
        return new WordPressShopManagers();
    }

    protected function user(array $capabilities): int
    {
        return $this->makeUser('Staff', $capabilities);
    }

    protected function gone(): int
    {
        return $this->goneUser();
    }
}
