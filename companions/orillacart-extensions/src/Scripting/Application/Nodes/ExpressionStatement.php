<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** A call or another expression that acts, its value dropped. */
final readonly class ExpressionStatement extends Line
{
    public function __construct(At $at, private Expression $expression)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        $this->expression->value($c, $f);

        return self::NEXT;
    }
}
