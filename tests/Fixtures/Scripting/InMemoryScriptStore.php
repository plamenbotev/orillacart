<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Scripting;

use OrillaCart\Scripting\Application\GeneratedCodeGate;
use OrillaCart\Scripting\Application\ScriptStore;

/**
 * Defines the classes in memory; remembers what it was given. As strict as the site's store: what the gate refuses
 * is never defined, and a key loads only the class its source declares.
 */
final class InMemoryScriptStore implements ScriptStore
{
    /** @var array<string, string> key → source */
    public array $kept = [];

    public function site(): string
    {
        return '1';
    }

    public function load(string $key, string $className): bool
    {
        if (!isset($this->kept[$key]) || GeneratedCodeGate::declares($this->kept[$key]) !== ltrim($className, '\\')) {
            return false;
        }
        if (!class_exists($className, false)) {
            eval(substr($this->kept[$key], 5));
        }

        return class_exists($className, false);
    }

    public function put(string $key, string $className, string $source): void
    {
        $refused = GeneratedCodeGate::refuse($source, $this->site());
        if ($refused !== null) {
            throw new \InvalidArgumentException('The compiled code was refused: ' . $refused);
        }
        if (!class_exists($className, false)) {
            eval(substr($source, 5));
        }
        $this->kept[$key] = $source;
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
