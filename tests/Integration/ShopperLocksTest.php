<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Checkout\Infrastructure\WordPress\DatabaseShopperLocks;
use PHPUnit\Framework\TestCase;

/** PLAN 1008: a shopper's turn is the database's, so another server's request holding it keeps this one waiting. */
final class ShopperLocksTest extends TestCase
{
    public function testAShoppersTurnHeldElsewhereKeepsThisRequestOutUntilItIsLetGo(): void
    {
        // Another server's request, on a connection of its own.
        $setting = static fn(string $name): string => \is_string($value = \constant($name)) ? $value : '';
        $other = new \wpdb($setting('DB_USER'), $setting('DB_PASSWORD'), $setting('DB_NAME'), $setting('DB_HOST'));
        self::assertSame('1', $other->get_var((string) $other->prepare('SELECT GET_LOCK(%s, 0)', DatabaseShopperLocks::name('customer:7'))));
        $locks = new DatabaseShopperLocks();
        try {
            self::assertFalse($locks->hold('customer:7'), 'her other order keeps her turn');
            self::assertTrue($locks->hold('customer:8'), 'another shopper is not kept waiting');
        } finally {
            $other->query((string) $other->prepare('SELECT RELEASE_LOCK(%s)', DatabaseShopperLocks::name('customer:7')));
            $locks->releaseAll();
            $other->close();
        }

        self::assertTrue($locks->hold('customer:7'), 'let go of, it is hers to take');
        $locks->releaseAll();
        self::assertSame('1', $other->db_connect(false) ? $other->get_var((string) $other->prepare('SELECT IS_FREE_LOCK(%s)', DatabaseShopperLocks::name('customer:7'))) : null, 'and let go of again');
    }
}
