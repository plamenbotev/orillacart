<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** A variable read: the value of its cell in the function's frame. */
final readonly class Variable implements Expression
{
    public function __construct(private string $name) {}

    public function value(Context $c, Frame $f): mixed
    {
        return $f->cells[$this->name]->v;
    }
}
