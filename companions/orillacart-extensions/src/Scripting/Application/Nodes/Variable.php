<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** A variable read: the value of its cell in the function's frame. */
final readonly class Variable implements Expression
{
    public function __construct(private string $name) {}

    public function value(Context $c, Frame $f): mixed
    {
        return $f->cells[$this->name]->v;
    }
}
