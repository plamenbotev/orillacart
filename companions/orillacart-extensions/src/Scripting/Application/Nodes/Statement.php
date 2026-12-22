<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/**
 * A statement of a prepared program, as the Engine made it (design 82): run with the run's context and the
 * function's frame, it answers how the statements after it go on.
 */
interface Statement
{
    /** The next statement runs. */
    public const int NEXT = 0;
    /** The innermost loop ends. */
    public const int BREAK = 1;
    /** The innermost loop takes its next pass. */
    public const int CONTINUE = 2;
    /** The function returns what its frame holds. */
    public const int RETURN = 3;

    public function run(Context $c, Frame $f): int;
}
