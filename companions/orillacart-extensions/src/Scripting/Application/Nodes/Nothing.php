<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** A statement the Compiler refused and wrote as nothing: only its line. */
final readonly class Nothing extends Line
{
    protected function then(Context $c, Frame $f): int
    {

        return self::NEXT;
    }
}
