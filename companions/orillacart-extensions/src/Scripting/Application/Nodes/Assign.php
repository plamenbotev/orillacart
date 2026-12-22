<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `a.b[c] = value`: the variable takes a copy with the member set (Ops::assign). */
final readonly class Assign extends Line
{
    /** @param list<string|Expression> $path each member written out, or a key worked out */
    public function __construct(At $at, private string $name, private array $path, private Expression $value)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        // The variable as it is now, then the path, then the value: the order PHP read them in.
        $current = $f->cells[$this->name]->v;
        $keys = [];
        foreach ($this->path as $key) {
            $keys[] = \is_string($key) ? $key : Ops::key($key->value($c, $f));
        }
        $f->cells[$this->name]->v = Ops::assign($current, $keys, $this->value->value($c, $f));

        return self::NEXT;
    }
}
