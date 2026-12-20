<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\HeldTokens;
use OrillaCart\Shared\Domain\IssuedTokens;

/**
 * The tokens an OAuth client holds for the key the owner connected it with: an access token for an hour, and a
 * refresh token that gets a new pair once. Only their hashes are kept; revoking the key ends them. How they rotate
 * is HeldTokens', as for an agent platform's link: a replaced refresh token shown again ends the grant, unless it
 * comes within a minute of the rotation.
 */
#[ORM\Entity]
#[ORM\Table(name: 'oauth_tokens')]
#[ORM\UniqueConstraint(name: 'oauth_access_hash', columns: ['access_hash'])]
#[ORM\UniqueConstraint(name: 'oauth_refresh_hash', columns: ['refresh_hash'])]
#[ORM\Index(name: 'oauth_previous_refresh_hash', columns: ['previous_refresh_hash'])]
class OAuthToken
{
    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Embedded(class: HeldTokens::class, columnPrefix: false)]
    private HeldTokens $tokens;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: ApiKey::class)]
        #[ORM\JoinColumn(name: 'api_key_id', nullable: false, onDelete: 'CASCADE')]
        private ApiKey $key,
        #[ORM\Column(length: 255)]
        private string $clientId,
        IssuedTokens $tokens,
    ) {
        $this->tokens = HeldTokens::of($tokens);
    }

    /** The token given out with a pair of tokens just made. */
    public static function issued(ApiKey $key, string $clientId, IssuedTokens $tokens): self
    {
        return new self($key, $clientId, $tokens);
    }

    public function key(): ApiKey
    {
        return $this->key;
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function accessExpiresAt(): \DateTimeImmutable
    {
        return $this->tokens->accessExpiresAt();
    }

    public function refreshExpiresAt(): \DateTimeImmutable
    {
        return $this->tokens->refreshExpiresAt();
    }

    /** Whether the refresh token with this hash is the one the token holds now. */
    /** Whether the access token with this hash is the one held now, compared exactly. */
    public function grants(string $accessHash): bool
    {
        return $this->tokens->grants($accessHash);
    }

    public function refreshes(string $refreshHash): bool
    {
        return $this->tokens->refreshes($refreshHash);
    }

    /** Whether the refresh token with this hash is the one the last rotation replaced, less than $seconds ago. */
    public function replacedJustNow(string $refreshHash, \DateTimeImmutable $now, int $seconds): bool
    {
        return $this->tokens->replacedJustNow($refreshHash, $now, $seconds);
    }

    /** A refresh: a new pair, the old one gone. */
    public function rotate(IssuedTokens $tokens, \DateTimeImmutable $now): void
    {
        $this->tokens = $this->tokens->rotated($tokens, $now);
    }
}
