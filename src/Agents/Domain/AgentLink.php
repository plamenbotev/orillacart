<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\HeldTokens;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Shared\Domain\LastUse;

/**
 * A buyer's account linked to a platform whose agents shop for them (design 76): the customer, the platform's
 * OAuth client, what the buyer allowed, and the one pair of tokens the platform holds now, kept as hashes. A
 * customer has one link with a client; allowing it again gives the link a new pair. The refresh token is used
 * once: the one it replaced, shown again a while later, ends the link, as someone else has it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'agent_links')]
#[ORM\UniqueConstraint(name: 'agent_link_pair', columns: ['customer_id', 'client_id'])]
#[ORM\UniqueConstraint(name: 'agent_link_access', columns: ['access_hash'])]
#[ORM\UniqueConstraint(name: 'agent_link_refresh', columns: ['refresh_hash'])]
#[ORM\Index(name: 'agent_link_previous', columns: ['previous_refresh_hash'])]
class AgentLink
{
    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** The pair the platform holds now; how it rotates is HeldTokens'. */
    #[ORM\Embedded(class: HeldTokens::class, columnPrefix: false)]
    private HeldTokens $tokens;

    /** When its token last came with a request, to the nearest few minutes. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    public function __construct(
        #[ORM\Column]
        private int $customerId,
        /** The client's id: the https address of its metadata document. */
        #[ORM\Column(length: 255)]
        private string $clientId,
        /** The host of that address: what the buyer and the owner know the platform by. */
        #[ORM\Column(length: 100)]
        private string $platform,
        /** The scopes the buyer allowed, with spaces between. */
        #[ORM\Column(length: 255)]
        private string $scopes,
        IssuedTokens $tokens,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->tokens = HeldTokens::of($tokens);
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The link is not saved yet.');
    }

    public function customerId(): int
    {
        return $this->customerId;
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function platform(): string
    {
        return $this->platform;
    }

    /** @return list<string> */
    public function scopes(): array
    {
        return $this->scopes === '' ? [] : explode(' ', $this->scopes);
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function lastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function accessExpiresAt(): \DateTimeImmutable
    {
        return $this->tokens->accessExpiresAt();
    }

    public function refreshExpiresAt(): \DateTimeImmutable
    {
        return $this->tokens->refreshExpiresAt();
    }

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

    public function rotate(IssuedTokens $tokens, \DateTimeImmutable $now): void
    {
        $this->tokens = $this->tokens->rotated($tokens, $now);
    }

    /** Its token came with a request; whether that is worth writing (not within $seconds of the last). */
    public function used(\DateTimeImmutable $now, int $seconds): bool
    {
        if (!LastUse::worthWriting($this->lastUsedAt, $now, $seconds)) {
            return false;
        }
        $this->lastUsedAt = $now;

        return true;
    }
}
