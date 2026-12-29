<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Infrastructure\WordPress;

use OrillaCart\Shared\WordPress\Transients;
use OrillaCart\Tax\Application\TaxQuoteCache;

/**
 * Tax services' answers in WordPress transients: in the object cache where the site has one, in the options
 * table otherwise, gone after their time either way.
 */
final readonly class TransientTaxQuoteCache implements TaxQuoteCache
{
    private const string PREFIX = 'orillacart_tax_';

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
