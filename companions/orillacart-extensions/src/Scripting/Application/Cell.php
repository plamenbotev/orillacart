<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * One variable of a running script: the functions that see it share the cell, so a change one makes the others
 * read. A block that runs again makes its variables new cells, which parts them from functions made before.
 *
 * @internal of the Engine
 */
final class Cell
{
    public function __construct(public mixed $v = null) {}
}
