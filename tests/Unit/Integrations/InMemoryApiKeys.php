<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Integrations;

use OrillaCart\Integrations\Domain\ApiKey;
use OrillaCart\Integrations\Domain\ApiKeyRepository;

/** The API keys in memory, for the tests of what keeps and reads them. */
final class InMemoryApiKeys implements ApiKeyRepository
{
    /** @var list<ApiKey> */
    public array $keys = [];
    public int $saves = 0;

    public function all(): array
    {
        return array_reverse($this->keys);
    }

    public function find(int $id): ?ApiKey
    {
        foreach ($this->keys as $key) {
            if ($key->id() === $id) {
                return $key;
            }
        }

        return null;
    }

    public function withHash(string $hash): ?ApiKey
    {
        foreach ($this->keys as $key) {
            if (new \ReflectionProperty(ApiKey::class, 'hash')->getValue($key) === $hash) {
                return $key;
            }
        }

        return null;
    }

    public function ofClient(string $client, int $userId): ?ApiKey
    {
        foreach ($this->keys as $key) {
            if ($key->client() === $client && $key->userId() === $userId) {
                return $key;
            }
        }

        return null;
    }

    public function save(ApiKey $key): void
    {
        ++$this->saves;
        if (!\in_array($key, $this->keys, true)) {
            new \ReflectionProperty(ApiKey::class, 'id')->setValue($key, \count($this->keys) + 1);
            $this->keys[] = $key;
        }
    }

    public function remove(ApiKey $key): void
    {
        $this->keys = array_values(array_filter($this->keys, static fn(ApiKey $other): bool => $other !== $key));
    }
}
