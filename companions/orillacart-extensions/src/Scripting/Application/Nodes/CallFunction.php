<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** `name(args)`: one of the program's own functions, by the name the checked script gave it. */
final readonly class CallFunction implements Expression
{
    /** @param list<Expression> $args */
    public function __construct(private Functions $functions, private string $name, private array $args) {}

    public function value(Context $c, Frame $f): mixed
    {
        return $this->functions->get($this->name)->call($c, Args::values($this->args, $c, $f), []);
    }
}
