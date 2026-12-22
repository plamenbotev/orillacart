<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Scripting;

use OrillaCart\Scripting\Application\ScriptStore;

/**
 * Keeps the prepared programs in memory; remembers what it was given. As strict as the site's store: a key loads
 * only what was put under it, as it was put.
 */
final class InMemoryScriptStore implements ScriptStore
{
    /** @var array<string, array<mixed>> key → program */
    public array $kept = [];

    public function site(): string
    {
        return '1';
    }

    public function load(string $key): ?array
    {
        return $this->kept[$key] ?? null;
    }

    public function put(string $key, array $program): void
    {
        $this->kept[$key] = $program;
    }

    public function forget(string $keyPrefix): void
    {
        foreach (array_keys($this->kept) as $key) {
            if (str_starts_with($key, $keyPrefix)) {
                unset($this->kept[$key]);
            }
        }
    }
}
