<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** `return value`: what the function answers, told to the context on its way out. */
final readonly class ReturnValue extends Line
{
    public function __construct(At $at, private ?Expression $value)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        $f->returned = $c->result($this->value === null ? null : $this->value->value($c, $f));

        return self::RETURN;
    }
}
