<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * The pair of tokens a client holds now, as an agent platform's link and an API key's OAuth grant keep it (PLAN
 * 1206): the digests and when each ends, and the refresh token the last rotation replaced. The one owner of a
 * rotation: a refresh token is used once, and the one it replaced, shown again, is told apart from an unknown
 * one. It means the token leaked and the grant ends (OAuth 2.1 §6.1), unless it comes within a few seconds of the
 * rotation, as when a client sent two refreshes at once: that one is refused and the grant kept.
 *
 * Embedded without a prefix: the columns are named as the two tables had them.
 */
#[ORM\Embeddable]
final class HeldTokens
{
    /** The hash of the refresh token the last rotation replaced; null until the first. */
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $previousRefreshHash = null;

    /** When the last rotation was; null until the first. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $rotatedAt = null;

    private function __construct(
        #[ORM\Column(length: 64)]
        private string $accessHash,
        #[ORM\Column]
        private \DateTimeImmutable $accessExpiresAt,
        #[ORM\Column(length: 64)]
        private string $refreshHash,
        #[ORM\Column]
        private \DateTimeImmutable $refreshExpiresAt,
    ) {}

    /** The tokens just given out, before any rotation. */
    public static function of(IssuedTokens $tokens): self
    {
        return new self($tokens->accessHash, $tokens->accessExpiresAt, $tokens->refreshHash, $tokens->refreshExpiresAt);
    }

    /** After a refresh: the new pair, the old one gone; the old refresh token's hash is kept to recognise it. */
    public function rotated(IssuedTokens $tokens, \DateTimeImmutable $now): self
    {
        $next = self::of($tokens);
        $next->previousRefreshHash = $this->refreshHash;
        $next->rotatedAt = $now;

        return $next;
    }

    public function accessExpiresAt(): \DateTimeImmutable
    {
        return $this->accessExpiresAt;
    }

    public function refreshExpiresAt(): \DateTimeImmutable
    {
        return $this->refreshExpiresAt;
    }

    /**
     * Whether the access token with this hash is the one held now: the lookup by it compares in the table's
     * collation, which ignores letter case; this compares it exactly.
     */
    public function grants(string $accessHash): bool
    {
        return hash_equals($this->accessHash, $accessHash);
    }

    /** Whether the refresh token with this hash is the one held now. */
    public function refreshes(string $refreshHash): bool
    {
        return hash_equals($this->refreshHash, $refreshHash);
    }

    /**
     * Whether the refresh token with this hash is the one the last rotation replaced, and that rotation was less
     * than $seconds before $now: a refresh sent at the same time as the one that rotated it, not a leaked token.
     */
    public function replacedJustNow(string $refreshHash, \DateTimeImmutable $now, int $seconds): bool
    {
        return $this->previousRefreshHash !== null && hash_equals($this->previousRefreshHash, $refreshHash)
            && $this->rotatedAt !== null && $now->getTimestamp() - $this->rotatedAt->getTimestamp() < $seconds;
    }
}
