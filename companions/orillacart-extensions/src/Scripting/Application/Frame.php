<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * One call of a script's function: its variables by name, and what it returned.
 *
 * @internal of the Engine
 */
final class Frame
{
    public mixed $returned = null;

    /**
     * @param array<string, Cell> $cells the variables it shares with the function that made it, if it was made as a value
     */
    public function __construct(public array $cells = []) {}
}
