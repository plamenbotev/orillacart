<?php

declare(strict_types=1);

namespace OrillaCart\Audit\Application\Dto;

/**
 * A change for the change log: who made it, the route it went to (as its pattern and as called), and what was sent;
 * by() for one made on the admin's screens, then via() for one an assistant or an API key made.
 */
final readonly class RecordedChange
{
    /**
     * @param array<array-key, mixed> $values  what was sent
     * @param string|null             $via     "assistant" or "api_key" when the change did not come from the admin's screens
     * @param string|null             $keyName the API key it came with
     * @param string|null             $ended   "refused" or "failed" for a call that may have changed a part before it did
     */
    private function __construct(
        public ?int $userId,
        public string $method,
        public string $route,
        public string $path,
        public array $values,
        public ?string $via = null,
        public ?string $keyName = null,
        public ?string $ended = null,
    ) {}

    /**
     * @param string                  $route the route's pattern: /orders/{id}/notes
     * @param string                  $path  the route as called: /orders/12/notes
     * @param array<array-key, mixed> $values
     */
    public static function by(?int $userId, string $method, string $route, string $path, array $values): self
    {
        return new self($userId, $method, $route, $path, $values);
    }

    /** The same change, made by an assistant or with an API key (RouteDefinition::VIA_*), and the key's name. */
    public function via(?string $via, ?string $keyName): self
    {
        return new self($this->userId, $this->method, $this->route, $this->path, $this->values, $via, $keyName, $this->ended);
    }

    /** The same change, whose call was refused or failed; null for one that went through. */
    public function ended(?string $how): self
    {
        return new self($this->userId, $this->method, $this->route, $this->path, $this->values, $this->via, $this->keyName, $how);
    }
}
