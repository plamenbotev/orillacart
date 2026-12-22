<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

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
