<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** A value written out. */
final readonly class Value implements Expression
{
    public function __construct(private string|int|float|bool|null $value) {}

    public function value(Context $c, Frame $f): string|int|float|bool|null
    {
        return $this->value;
    }
}
