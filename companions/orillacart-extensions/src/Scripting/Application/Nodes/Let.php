<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Cell;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** `let name = value`: a new variable, so a function made earlier keeps the one it shares. */
final readonly class Let extends Line
{
    public function __construct(At $at, private string $name, private Expression $value)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        // Made before the value is worked out: a function in the value may call itself by this name.
        $f->cells[$this->name] = $cell = new Cell();
        $cell->v = $this->value->value($c, $f);

        return self::NEXT;
    }
}
