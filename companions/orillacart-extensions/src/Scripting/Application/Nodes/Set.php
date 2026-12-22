<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** `name = value`: the variable changes, for every function that shares it. */
final readonly class Set extends Line
{
    public function __construct(At $at, private string $name, private Expression $value)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        $f->cells[$this->name]->v = $this->value->value($c, $f);

        return self::NEXT;
    }
}
