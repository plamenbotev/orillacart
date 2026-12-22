<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

/** `f(args)` where f is a value: a function the script made, held to how many arguments it takes (Ops::invoke). */
final readonly class Invoke implements Expression
{
    /** @param list<Expression> $args */
    public function __construct(private Expression $callee, private array $args) {}

    public function value(Context $c, Frame $f): mixed
    {
        $function = $this->callee->value($c, $f);

        return Ops::invoke($function, Args::values($this->args, $c, $f));
    }
}
