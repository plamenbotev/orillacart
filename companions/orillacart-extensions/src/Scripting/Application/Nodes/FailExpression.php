<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `fail error` as a value: the script's failure, which its `try` may catch. */
final readonly class FailExpression implements Expression
{
    public function __construct(private Expression $error) {}

    public function value(Context $c, Frame $f): never
    {
        throw Ops::failure($this->error->value($c, $f));
    }
}
