<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Http;

use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;

/**
 * Who the request is, as a test sets it, answered as WordPress answers (AuthorizationContract): a visitor holds
 * nothing, whatever capabilities are set; a user holds those and what they give of the shop's rights (StaffRights).
 */
final class FakeAuthorization implements Authorization
{
    /** @param list<string> $capabilities */
    public function __construct(
        public bool $loggedIn = false,
        public array $capabilities = [],
        public ?int $userId = null,
    ) {}

    /** A signed-in user always has an id: the one the test gave, else 1. */
    public function userId(): ?int
    {
        return $this->loggedIn ? $this->userId ?? 1 : null;
    }

    public function isLoggedIn(): bool
    {
        return $this->loggedIn;
    }

    public function isGranted(string $capability): bool
    {
        return $this->loggedIn && $capability !== '' && \in_array($capability, [...$this->capabilities, ...Capability::held($this->capabilities)], true);
    }
}
