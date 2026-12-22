<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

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
