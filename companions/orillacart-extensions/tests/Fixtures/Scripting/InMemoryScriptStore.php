<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCartExtensions\Scripting\Application\ScriptStore;

/**
 * Keeps the prepared programs in memory; remembers what it was given. As strict as the site's store: a key loads
 * only what was put under it, as it was put.
 */
final class InMemoryScriptStore implements ScriptStore
{
    /** @var array<string, array<mixed>> key → program */
    public array $kept = [];

    /** @param string $site another has none of the programs this process keeps for the first */
    public function __construct(private readonly string $site = '1') {}

    public function site(): string
    {
        return $this->site;
    }

    public function load(string $key): ?array
    {
        return $this->kept[$key] ?? null;
    }

    public function put(string $key, array $program): void
    {
        $this->kept[$key] = $program;
    }
}
