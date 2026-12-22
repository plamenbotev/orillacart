<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `a ? a : b` written with the same `a`: the test read once. */
final readonly class Either implements Expression
{
    public function __construct(private Expression $test, private Expression $else) {}

    public function value(Context $c, Frame $f): mixed
    {
        $value = $this->test->value($c, $f);

        return Ops::truthy($value) ? $value : $this->else->value($c, $f);
    }
}
