<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\LastUse;

/**
 * A key an integration (an accounting app, a warehouse, a script) calls the shop's API with, as the shop manager
 * who made it, within its scope and its role (design 78): at each call it may do what the role allows and its
 * maker may still do. Only the key's hash is kept; its first characters name it on the screen.
 */
#[ORM\Entity]
#[ORM\Table(name: 'api_keys')]
#[ORM\UniqueConstraint(name: 'api_key_hash', columns: ['hash'])]
class ApiKey
{
    public const int MAX_NAME_LENGTH = 100;

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    /**
     * What the owner chose for the AI assistant that uses the key; null for the defaults.
     *
     * @var array<array-key, mixed>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $assistant = null;

    /** The OAuth client the owner connected with it (its client_id); null for a key made in the admin. */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $client = null;

    /**
     * @param string $prefix the key's first characters, to tell it from the others: "oc_3f9a1c2b"
     * @param string $hash   the key's SHA-256
     *
     * @throws IntegrationRuleViolation for a name empty or too long
     */
    public function __construct(
        #[ORM\Column(length: 100)]
        private string $name,
        #[ORM\Column]
        private int $userId,
        #[ORM\Column(length: 20, enumType: ApiKeyScope::class)]
        private ApiKeyScope $scope,
        #[ORM\Column(length: 16)]
        private string $prefix,
        #[ORM\Column(length: 64)]
        private string $hash,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        /** One of the shop's staff roles, by its name in WordPress. A role that is gone leaves the key nothing. */
        #[ORM\Column(length: 60, options: ['default' => ''])]
        private string $role = '',
        /** Who holds it: the one door it opens (KeyHolder). */
        #[ORM\Column(length: 20, enumType: KeyHolder::class, options: ['default' => 'integration'])]
        private KeyHolder $holder = KeyHolder::Integration,
    ) {
        $this->name = trim($name);
        if ($this->name === '' || mb_strlen($this->name) > self::MAX_NAME_LENGTH) {
            throw new IntegrationRuleViolation('Name the key in 1 to %d characters.', 'orillacart_invalid_api_key_name', values: [self::MAX_NAME_LENGTH]);
        }
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The key has no id until it is saved.');
    }

    public function name(): string
    {
        return $this->name;
    }

    public function userId(): int
    {
        return $this->userId;
    }

    public function scope(): ApiKeyScope
    {
        return $this->scope;
    }

    public function prefix(): string
    {
        return $this->prefix;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function lastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function client(): ?string
    {
        return $this->client;
    }

    /**
     * The key an OAuth client connects with: made when the owner said yes, and given its scope and role again when
     * they say yes once more. A new yes is to what its page says, so what the owner chose for the assistant before, such
     * as not to be asked about something, starts again from the defaults. An app that connects so is an assistant's.
     */
    public function connect(string $client, ApiKeyScope $scope, string $role): void
    {
        $this->holder = KeyHolder::Assistant;
        $this->client = $client;
        $this->scope = $scope;
        $this->role = $role;
        $this->assistant = null;
    }

    public function holder(): KeyHolder
    {
        return $this->holder;
    }

    public function role(): string
    {
        return $this->role;
    }

    /** @return array<array-key, mixed>|null */
    public function assistant(): ?array
    {
        return $this->assistant;
    }

    /**
     * @param array<array-key, mixed> $choices
     */
    public function chooseForAssistant(array $choices): void
    {
        if ($this->holder !== KeyHolder::Assistant) {
            throw new IntegrationRuleViolation('This key is an integration\'s: it calls the shop\'s API and has no assistant to choose for. Make a key for an assistant instead.', 'orillacart_not_an_assistants_key');
        }
        $this->assistant = $choices;
    }

    /** @return bool whether it was not used within the minute before, so the use is worth saving */
    public function use(\DateTimeImmutable $at): bool
    {
        if (!LastUse::worthWriting($this->lastUsedAt, $at, 60)) {
            return false;
        }
        $this->lastUsedAt = $at;

        return true;
    }
}
