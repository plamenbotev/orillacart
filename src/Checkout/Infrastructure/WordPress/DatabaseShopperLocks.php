<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Infrastructure\WordPress;

use OrillaCart\Checkout\Application\ShopperLocks;

/**
 * The database's named locks, one per shopper of the site: held by this request's connection until it lets go, or
 * ends. Every server of the site asks the same database, so they wait for one another.
 */
final class DatabaseShopperLocks implements ShopperLocks
{
    /** How long a shopper's second order waits for their first: placing one that waits for a transfer is quick. */
    private const int WAIT_SECONDS = 5;

    /** @var array<string, true> */
    private array $held = [];

    public function hold(string $who): bool
    {
        $name = self::name($who);
        if (isset($this->held[$name])) {
            return true;
        }
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        if ($wpdb->get_var((string) $wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, self::WAIT_SECONDS)) !== '1') {
            return false;
        }
        $this->held[$name] = true;

        return true;
    }

    public function releaseAll(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        foreach (array_keys($this->held) as $name) {
            $wpdb->query((string) $wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
        $this->held = [];
    }

    /** At most 64 characters, as MySQL takes; of this site, by its tables' prefix. */
    public static function name(string $who): string
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);

        return 'orillacart_shopper_' . substr(hash('sha256', $wpdb->prefix . '|' . $who), 0, 40);
    }
}
