<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `not a`, `-a`, `+a`. */
final readonly class Unary implements Expression
{
    public function __construct(private string $op, private Expression $operand) {}

    public function value(Context $c, Frame $f): mixed
    {
        $value = $this->operand->value($c, $f);

        return match ($this->op) {
            'not' => !Ops::truthy($value),
            'negative' => Ops::neg($value),
            default => Ops::add(0, $value),
        };
    }
}
