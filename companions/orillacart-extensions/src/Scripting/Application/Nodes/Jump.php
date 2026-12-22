<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** `break`, `continue`. */
final readonly class Jump extends Line
{
    /** @param Statement::BREAK|Statement::CONTINUE $how */
    public function __construct(At $at, private int $how)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {

        return $this->how;
    }
}
