<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

/** `fail error` as a value: the script's failure, which its `try` may catch. */
final readonly class FailExpression implements Expression
{
    public function __construct(private Expression $error) {}

    public function value(Context $c, Frame $f): never
    {
        throw Ops::failure($this->error->value($c, $f));
    }
}
