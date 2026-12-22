<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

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
