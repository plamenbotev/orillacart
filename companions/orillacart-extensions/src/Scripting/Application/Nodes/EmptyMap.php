<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `{}`: an empty map, which JSON writes as one (Ops::emptyMap). */
final readonly class EmptyMap implements Expression
{
    public function value(Context $c, Frame $f): mixed
    {
        return Ops::emptyMap();
    }
}
