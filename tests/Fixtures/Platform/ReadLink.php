<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Platform;

use PHPUnit\Framework\Assert;

/** A link the shop made, read as the request that opens it reads it: the contracts of the ports that make links (PLAN 1160). */
final class ReadLink
{
    /** @return array<int|string, mixed> the link's query, read as PHP reads a request's */
    public static function query(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return $query;
    }

    /** The text the link's query carries under the name; null for none. */
    public static function value(string $url, string $name): ?string
    {
        $value = self::query($url)[$name] ?? null;

        return \is_string($value) ? $value : null;
    }

    /** The link without its query. */
    public static function page(string $url): string
    {
        return explode('?', $url, 2)[0];
    }

    /** The link is whole, with its scheme and host: it is sent in mail and to providers, where nothing completes it. */
    public static function assertWhole(string $url): void
    {
        Assert::assertMatchesRegularExpression('#^https?://[^/?\#]+#', $url, 'whole, with its host');
    }

    /** The link is whole and carries the value under its name, read back whole. */
    public static function assertCarries(string $url, string $name, string $value): void
    {
        self::assertWhole($url);
        Assert::assertSame($value, self::query($url)[$name] ?? null, "{$name}, read back whole");
    }

    /** A value with what a link must encode: a plus, a slash, an equals sign, an ampersand, a hash and a space. */
    public const string AWKWARD = 'a1+b2/c3=d4&e5#f6 g7';
}
