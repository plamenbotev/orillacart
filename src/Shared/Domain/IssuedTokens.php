<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * A pair of OAuth tokens the shop gave out, as it keeps them: the digest of each, never the token, and when each
 * ends. The one owner of how a token is kept, for a buyer's link with an agent platform (design 76) and an API
 * key's tokens alike: the token is looked up by the same digest. An API key's secret and an OAuth authorization
 * code, the shop's and the agents' link codes, are kept by the same digest too (PLAN 1128), and so are a cart's
 * token and its recovery link's, an account confirmation's, an upload's and a gift card's code (PLAN 1164).
 */
final readonly class IssuedTokens
{
    private function __construct(
        public string $accessHash,
        public \DateTimeImmutable $accessExpiresAt,
        public string $refreshHash,
        public \DateTimeImmutable $refreshExpiresAt,
    ) {}

    /**
     * The tokens just made, kept as their digests.
     *
     * @param int $accessSeconds  how long the access token holds
     * @param int $refreshSeconds how long the refresh token holds
     */
    public static function issued(#[\SensitiveParameter] string $access, #[\SensitiveParameter] string $refresh, \DateTimeImmutable $now, int $accessSeconds, int $refreshSeconds): self
    {
        return new self(self::digest($access), $now->modify('+' . $accessSeconds . ' seconds'), self::digest($refresh), $now->modify('+' . $refreshSeconds . ' seconds'));
    }

    /** How a token is looked up: by the digest the shop keeps of it. */
    public static function digest(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
