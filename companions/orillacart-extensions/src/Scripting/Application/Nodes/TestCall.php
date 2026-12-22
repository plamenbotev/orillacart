<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `value is name(args)`, `is not`: one of the language's tests. */
final readonly class TestCall implements Expression
{
    /** @param list<Expression> $args */
    public function __construct(private string $name, private bool $negated, private Expression $value, private array $args) {}

    public function value(Context $c, Frame $f): bool
    {
        $subject = $this->value->value($c, $f);
        $holds = Ops::test($this->name, $subject, Args::values($this->args, $c, $f));

        return $this->negated ? !$holds : $holds;
    }
}
