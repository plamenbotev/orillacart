<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `a.b`, `a[k]`: a member or an item of a value, through Ops. */
final readonly class Get implements Expression
{
    public function __construct(private Expression $object, private Expression $key) {}

    public function value(Context $c, Frame $f): mixed
    {
        $value = $this->object->value($c, $f);

        return Ops::get($value, $this->key->value($c, $f));
    }
}
