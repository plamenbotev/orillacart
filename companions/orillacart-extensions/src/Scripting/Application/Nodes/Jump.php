<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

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
