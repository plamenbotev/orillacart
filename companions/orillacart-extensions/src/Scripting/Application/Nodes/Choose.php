<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `test ? then : else`. */
final readonly class Choose implements Expression
{
    public function __construct(private Expression $test, private Expression $then, private Expression $else) {}

    public function value(Context $c, Frame $f): mixed
    {
        return Ops::truthy($this->test->value($c, $f)) ? $this->then->value($c, $f) : $this->else->value($c, $f);
    }
}
