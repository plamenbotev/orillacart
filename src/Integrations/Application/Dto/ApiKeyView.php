<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Application\Dto;

use OrillaCart\Integrations\Domain\ApiKey;
use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ApiKeyView
{
    public function __construct(
        public int $id,
        public string $name,
        public int $userId,
        public string $user,
        /** read or read_write */
        public string $scope,
        /** The key's first characters, to tell it from the others. */
        public string $prefix,
        public string $createdAt,
        public ?string $lastUsedAt,
        /** The OAuth client the owner connected with it: an AI assistant's app; null for a key made here. */
        public ?string $client = null,
        /** The staff role it is held to, by its name in WordPress. */
        public string $role = '',
        /** Who holds it: "integration" (it calls the shop's API) or "assistant" (it calls the MCP endpoint only). */
        public string $holder = 'integration',
    ) {}

    public static function of(ApiKey $key, string $user): self
    {
        return new self($key->id(), $key->name(), $key->userId(), $user, $key->scope()->value, $key->prefix(), $key->createdAt()->format(\DATE_ATOM), $key->lastUsedAt()?->format(\DATE_ATOM), $key->client(), $key->role(), $key->holder()->value);
    }
}
