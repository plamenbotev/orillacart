<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** A statement the Compiler refused and wrote as nothing: only its line. */
final readonly class Nothing extends Line
{
    protected function then(Context $c, Frame $f): int
    {

        return self::NEXT;
    }
}
