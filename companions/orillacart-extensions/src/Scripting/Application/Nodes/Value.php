<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** A value written out. */
final readonly class Value implements Expression
{
    public function __construct(private string|int|float|bool|null $value) {}

    public function value(Context $c, Frame $f): string|int|float|bool|null
    {
        return $this->value;
    }
}
