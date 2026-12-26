<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * An email address that is nobody's: at a name kept for examples and tests (RFC 2606 and RFC 6761), such as
 * tester@example.com or buyer@shop.test. No mail can reach it, so a customer made to try something out may have it.
 * Since version 53.
 */
final class ReservedAddress
{
    private const array DOMAINS = ['example.com', 'example.net', 'example.org', 'example', 'invalid', 'localhost', 'test'];

    public static function is(string $address): bool
    {
        $at = strrpos($address, '@');
        $domain = rtrim(mb_strtolower(trim($at === false ? $address : substr($address, $at + 1))), '.>');

        return array_any(self::DOMAINS, static fn(string $reserved): bool => $domain === $reserved || str_ends_with($domain, '.' . $reserved));
    }
}
