<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

/** `test ? then : else`. */
final readonly class Choose implements Expression
{
    public function __construct(private Expression $test, private Expression $then, private Expression $else) {}

    public function value(Context $c, Frame $f): mixed
    {
        return Ops::truthy($this->test->value($c, $f)) ? $this->then->value($c, $f) : $this->else->value($c, $f);
    }
}
