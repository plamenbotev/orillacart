<?php

declare(strict_types=1);

namespace OrillaCart\Integrations\Application\Dto;

use OrillaCart\Integrations\Domain\ApiKeyScope;
use OrillaCart\Integrations\Domain\KeyHolder;

/** Who a request with a valid key acts as, and what it may do. */
final readonly class AuthenticatedKey
{
    /**
     * @param array<array-key, mixed>|null $assistant what the owner chose for the AI assistant that uses the key
     * @param KeyHolder                    $holder    who holds it: an assistant's opens the MCP endpoint only, an
     *                                                integration's the shop's routes and never that endpoint
     * @param string                       $role      the staff role the key is held to; '' or one that is gone:
     *                                                nothing
     */
    public function __construct(
        public int $keyId,
        public int $userId,
        public ApiKeyScope $scope,
        public string $name = '',
        public ?array $assistant = null,
        public KeyHolder $holder = KeyHolder::Integration,
        public string $role = '',
    ) {}
}
