<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `value|name(args)`: one of the language's filters, held to the room the run has left. */
final readonly class FilterCall implements Expression
{
    /** @param list<Expression> $args */
    public function __construct(private string $name, private Expression $value, private array $args) {}

    public function value(Context $c, Frame $f): mixed
    {
        $subject = $this->value->value($c, $f);
        $given = Args::values($this->args, $c, $f);

        return $c->bytes(Ops::filter($this->name, $subject, $given, $c->room()));
    }
}
