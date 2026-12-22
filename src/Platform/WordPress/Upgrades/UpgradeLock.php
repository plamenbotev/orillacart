<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Upgrades;

/**
 * One request at a time changes a site's tables: the shop's, then each add-on's. A database lock of the session's, so
 * it goes with a request that dies; the request that holds it may take it again inside.
 */
final readonly class UpgradeLock
{
    private function __construct(private \wpdb $wpdb, private string $name) {}

    /** The lock of the current site, or null when another request still holds it after $wait seconds. */
    public static function take(int $wait = 0): ?self
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        \assert($wpdb instanceof \wpdb);
        $name = 'orillacart_upgrade_' . $wpdb->prefix;

        return $wpdb->get_var((string) $wpdb->prepare('SELECT GET_LOCK(%s, %d)', $name, $wait)) === '1' ? new self($wpdb, $name) : null;
    }

    public function release(): void
    {
        $this->wpdb->query((string) $this->wpdb->prepare('SELECT RELEASE_LOCK(%s)', $this->name));
    }
}
