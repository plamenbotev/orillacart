<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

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
