<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * The variables a function can see where the compiler is, and whether it is inside a loop. A variable lives in the
 * block that declares it (`if`, `elif`, `else`, a loop, `try`, `catch`): a name declared in a branch is unknown after
 * it, so a value one branch never set cannot be read as null by mistake.
 */
final class Scope
{
    /** @var array<string, true> the names visible here */
    private array $names = [];
    /** @var list<list<string>> the names each open block declared, innermost last */
    private array $blocks = [];
    /** @var array<string, true> every name the function declared anywhere: its PHP variables */
    private array $all = [];
    private int $loops = 0;

    /**
     * @param list<string> $names
     */
    public function __construct(array $names)
    {
        foreach ($names as $name) {
            $this->names[$name] = true;
            $this->all[$name] = true;
        }
    }

    public function declare(string $name): void
    {
        if (!isset($this->names[$name]) && $this->blocks !== []) {
            $this->blocks[array_key_last($this->blocks)][] = $name;
        }
        $this->names[$name] = true;
        $this->all[$name] = true;
    }

    public function has(string $name): bool
    {
        return isset($this->names[$name]);
    }

    /**
     * The names visible here, in the order they were declared.
     *
     * @return list<string>
     */
    public function declared(): array
    {
        return array_keys($this->names);
    }

    /**
     * Every name the function declared, in any block: the variables its PHP sets to null at the start.
     *
     * @return list<string>
     */
    public function all(): array
    {
        return array_keys($this->all);
    }

    public function enterBlock(): void
    {
        $this->blocks[] = [];
    }

    /**
     * The names the innermost open block declared so far.
     *
     * @return list<string>
     */
    public function blockNames(): array
    {
        return $this->blocks === [] ? [] : $this->blocks[array_key_last($this->blocks)];
    }

    public function leaveBlock(): void
    {
        foreach (array_pop($this->blocks) ?? [] as $name) {
            unset($this->names[$name]);
        }
    }

    public function enterLoop(): void
    {
        ++$this->loops;
    }

    public function leaveLoop(): void
    {
        --$this->loops;
    }

    public function inLoop(): bool
    {
        return $this->loops > 0;
    }
}
