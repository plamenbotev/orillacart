<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** `[a, b]`: the items in the order written. */
final readonly class ListOf implements Expression
{
    /** @param list<Expression> $items */
    public function __construct(private array $items) {}

    /** @return list<mixed> */
    public function value(Context $c, Frame $f): array
    {
        return Args::values($this->items, $c, $f);
    }
}
