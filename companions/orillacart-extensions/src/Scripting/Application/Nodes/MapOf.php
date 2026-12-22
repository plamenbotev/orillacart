<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `{k: v, (key): v}`: each key, then its value, as an array written out reads them. */
final readonly class MapOf implements Expression
{
    /**
     * @param list<array{0: string|Expression, 1: Expression}> $pairs a key written out, or one worked out, and its value
     * @param bool                                             $kept  kept as the map it is (Ops::mapOf): a map PHP would take for a list
     */
    public function __construct(private array $pairs, private bool $kept) {}

    public function value(Context $c, Frame $f): mixed
    {
        $map = [];
        foreach ($this->pairs as [$key, $value]) {
            $key = \is_string($key) ? $key : Ops::key($key->value($c, $f));
            $map[$key] = $value->value($c, $f);
        }

        return $this->kept ? Ops::mapOf($map) : $map;
    }
}
