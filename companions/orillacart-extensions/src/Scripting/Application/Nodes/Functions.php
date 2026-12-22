<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

/** The program's own functions by name, for the calls among them: filled once the Engine has made them all. */
final class Functions
{
    /** @var array<string, Body> */
    private array $bodies = [];

    public function add(string $name, Body $body): void
    {
        $this->bodies[$name] = $body;
    }

    public function get(string $name): Body
    {
        return $this->bodies[$name] ?? throw new \UnexpectedValueException('Not a function of the program');
    }

    /** @return array<string, Body> */
    public function all(): array
    {
        return $this->bodies;
    }
}
