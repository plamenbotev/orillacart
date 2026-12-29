<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Infrastructure\WordPress;

use OrillaCart\Shared\WordPress\Transients;
use OrillaCart\Shipping\Application\RateCache;

/**
 * Shipping methods' answers in WordPress transients: in the object cache where the site has one, in the options
 * table otherwise, gone after their time either way.
 */
final readonly class TransientRateCache implements RateCache
{
    private const string PREFIX = 'orillacart_shipping_';

    public function get(string $key): ?array
    {
        return Transients::rows(self::name($key));
    }

    public function put(string $key, array $rows, int $seconds): void
    {
        Transients::keep(self::name($key), $rows, $seconds);
    }

    /** Transient names are at most 172 characters. */
    private static function name(string $key): string
    {
        return self::PREFIX . hash('sha256', $key);
    }
}
