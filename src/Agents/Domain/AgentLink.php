<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\IssuedTokens;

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

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $previousRefreshHash = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $rotatedAt = null;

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
        #[ORM\Column(length: 64)]
        private string $accessHash,
        #[ORM\Column]
        private \DateTimeImmutable $accessExpiresAt,
        #[ORM\Column(length: 64)]
        private string $refreshHash,
        #[ORM\Column]
        private \DateTimeImmutable $refreshExpiresAt,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {}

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
        return $this->accessExpiresAt;
    }

    public function refreshExpiresAt(): \DateTimeImmutable
    {
        return $this->refreshExpiresAt;
    }

    public function refreshes(string $refreshHash): bool
    {
        return hash_equals($this->refreshHash, $refreshHash);
    }

    /** Whether this hash is of the refresh token the last rotation replaced, less than $seconds before $now. */
    public function replacedJustNow(string $refreshHash, \DateTimeImmutable $now, int $seconds): bool
    {
        return $this->previousRefreshHash !== null && hash_equals($this->previousRefreshHash, $refreshHash)
            && $this->rotatedAt !== null && $now->getTimestamp() - $this->rotatedAt->getTimestamp() < $seconds;
    }

    public function rotate(IssuedTokens $tokens, \DateTimeImmutable $now): void
    {
        $this->previousRefreshHash = $this->refreshHash;
        $this->rotatedAt = $now;
        $this->accessHash = $tokens->accessHash;
        $this->accessExpiresAt = $tokens->accessExpiresAt;
        $this->refreshHash = $tokens->refreshHash;
        $this->refreshExpiresAt = $tokens->refreshExpiresAt;
    }

    /** Its token came with a request; whether that is worth writing (not within $seconds of the last). */
    public function used(\DateTimeImmutable $now, int $seconds): bool
    {
        if ($this->lastUsedAt !== null && $now->getTimestamp() - $this->lastUsedAt->getTimestamp() < $seconds) {
            return false;
        }
        $this->lastUsedAt = $now;

        return true;
    }
}
