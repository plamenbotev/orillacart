<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\UsedSignatures;
use Psr\Clock\ClockInterface;

/**
 * Taken signatures in rows of the site's options, each named for the digest of the signature's bytes and holding
 * until when it would expire. A claim is an insert the database refuses when the row is there, so of two requests
 * that carry the same signature at once only one is taken; what ran out is deleted first. Not the object cache:
 * one that evicts, or is not shared by every server, would take a copy again.
 */
final readonly class DatabaseUsedSignatures implements UsedSignatures
{
    private const string PREFIX = '_orillacart_ucp_sig_';

    public function __construct(private ClockInterface $clock) {}

    public function claim(string $signature, \DateTimeImmutable $until): bool
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $wpdb->query((string) $wpdb->prepare(
            'DELETE FROM %i WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d',
            $wpdb->options,
            $wpdb->esc_like(self::PREFIX) . '%',
            $this->clock->now()->getTimestamp(),
        ));

        return $wpdb->query((string) $wpdb->prepare(
            "INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, 'off')",
            $wpdb->options,
            self::PREFIX . hash('sha256', $signature),
            (string) $until->getTimestamp(),
        )) === 1;
    }
}
