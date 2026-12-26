<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\LinkCodes;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\WordPress\Transients;

/**
 * Link codes as transients, under the code's hash. delete_transient() says whether it deleted, so of two
 * requests with one code only one gets the grant.
 */
final readonly class TransientLinkCodes implements LinkCodes
{
    private const string KEY = 'orillacart_ulc_';
    private const string SPENT = 'orillacart_ulcs_';
    private const int SPENT_SECONDS = 600;
    private const string PATTERN = '/^ulc_[a-f0-9]{48}$/D';

    public function issue(array $grant, int $seconds): string
    {
        $code = 'ulc_' . bin2hex(random_bytes(24));
        Transients::keep(self::KEY . IssuedTokens::digest($code), $grant, $seconds);

        return $code;
    }

    public function redeem(#[\SensitiveParameter] string $code): ?array
    {
        if (preg_match(self::PATTERN, $code) !== 1) {
            return null;
        }
        $key = self::KEY . IssuedTokens::digest($code);
        $kept = get_transient($key);
        $grant = self::grant($kept);
        if ($grant === null || !delete_transient($key)) {
            return null;
        }
        Transients::keep(self::SPENT . IssuedTokens::digest($code), ['client' => $grant['client'], 'customer' => $grant['customer']], self::SPENT_SECONDS);

        return $grant;
    }

    public function spent(#[\SensitiveParameter] string $code): ?array
    {
        if (preg_match(self::PATTERN, $code) !== 1) {
            return null;
        }
        $spent = get_transient(self::SPENT . IssuedTokens::digest($code));

        return \is_array($spent) && \is_string($spent['client'] ?? null) && \is_int($spent['customer'] ?? null) ? ['client' => $spent['client'], 'customer' => $spent['customer']] : null;
    }

    /**
     * @return array{client: string, redirect: string, challenge: string, customer: int, scopes: list<string>, issued: int}|null
     */
    private static function grant(mixed $kept): ?array
    {
        if (!\is_array($kept) || !\is_string($kept['client'] ?? null) || !\is_string($kept['redirect'] ?? null) || !\is_string($kept['challenge'] ?? null)
            || !\is_int($kept['customer'] ?? null) || !\is_array($kept['scopes'] ?? null) || !\is_int($kept['issued'] ?? null)) {
            return null;
        }

        return [
            'client' => $kept['client'],
            'redirect' => $kept['redirect'],
            'challenge' => $kept['challenge'],
            'customer' => $kept['customer'],
            'scopes' => array_values(array_filter($kept['scopes'], \is_string(...))),
            'issued' => $kept['issued'],
        ];
    }
}
