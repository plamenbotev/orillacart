<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Checkout\Application\ShopperLocks;
use OrillaCart\Checkout\Infrastructure\WordPress\DatabaseShopperLocks;
use OrillaCart\Tests\Fixtures\Checkout\ShopperLocksContract;

/** The shoppers' turns as the database's named locks, to the same contract as the tests' (FakeShopperLocksTest). */
final class DatabaseShopperLocksTest extends ShopperLocksContract
{
    private ?DatabaseShopperLocks $locks = null;
    /** Another request's own connection to the database. */
    private ?\wpdb $elsewhere = null;
    /** @var list<string> the locks it took */
    private array $taken = [];

    protected function tearDown(): void
    {
        $this->locks?->releaseAll();
        $this->releasedElsewhere();
        $this->elsewhere?->close();
    }

    protected function locks(): ShopperLocks
    {
        return $this->locks ??= new DatabaseShopperLocks();
    }

    protected function takenElsewhere(string $who): bool
    {
        $setting = static fn(string $name): string => \is_string($value = \constant($name)) ? $value : '';
        $this->elsewhere ??= new \wpdb($setting('DB_USER'), $setting('DB_PASSWORD'), $setting('DB_NAME'), $setting('DB_HOST'));
        $name = DatabaseShopperLocks::name($who);
        if ($this->elsewhere->get_var((string) $this->elsewhere->prepare('SELECT GET_LOCK(%s, 0)', $name)) !== '1') {
            return false;
        }
        $this->taken[] = $name;

        return true;
    }

    protected function releasedElsewhere(): void
    {
        foreach ($this->taken as $name) {
            $this->elsewhere?->query((string) $this->elsewhere->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
        $this->taken = [];
    }
}
