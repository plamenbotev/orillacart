<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

/** `fail error`: the script's failure, which a `try` around it may catch. */
final readonly class FailStatement extends Line
{
    public function __construct(At $at, private Expression $error)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {

        throw Ops::failure($this->error->value($c, $f));
    }
}
