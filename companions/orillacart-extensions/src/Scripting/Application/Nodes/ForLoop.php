<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/** `for key, value in items`: a step for each pass, the pass's variables new each time. */
final readonly class ForLoop extends Line
{
    public function __construct(At $at, private Expression $items, private ?string $key, private string $value, private Block $body)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        foreach (Ops::iterable($this->items->value($c, $f)) as $k => $v) {
            $c->step();
            $done = $this->body->pass($c, $f, $this->key, $k, $this->value, $v);
            if ($done === self::BREAK) {
                break;
            }
            if ($done === self::RETURN) {
                return self::RETURN;
            }
        }

        return self::NEXT;
    }
}
