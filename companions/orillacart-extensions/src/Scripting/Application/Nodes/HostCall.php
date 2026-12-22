<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** `ns.name(args)`: a function of the host, through the context by the name the checked script wrote. */
final readonly class HostCall implements Expression
{
    /** @param list<Expression> $args */
    public function __construct(private string $name, private array $args) {}

    public function value(Context $c, Frame $f): mixed
    {
        return $c->call($this->name, Args::values($this->args, $c, $f));
    }
}
