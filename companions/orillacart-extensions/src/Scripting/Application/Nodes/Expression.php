<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/**
 * An expression of a prepared program, as the Engine made it (design 82): an object of one of the operations the
 * Compiler writes, called with the run's context and the function's frame for its value. A tenth of the memory of
 * a closure.
 */
interface Expression
{
    public function value(Context $c, Frame $f): mixed;
}
