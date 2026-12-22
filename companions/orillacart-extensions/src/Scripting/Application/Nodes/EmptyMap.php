<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

/** `{}`: an empty map, which JSON writes as one (Ops::emptyMap). */
final readonly class EmptyMap implements Expression
{
    public function value(Context $c, Frame $f): mixed
    {
        return Ops::emptyMap();
    }
}
