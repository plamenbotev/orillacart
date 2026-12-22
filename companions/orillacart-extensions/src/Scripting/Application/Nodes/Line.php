<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * A statement on its line: it tells the context where it stands (At), then does its own work. The one place a
 * statement's line is told, so the debugger, the error's line and the clock every 16 lines see every statement.
 */
abstract readonly class Line implements Statement
{
    public function __construct(protected At $at) {}

    final public function run(Context $c, Frame $f): int
    {
        $this->at->tell($c, $f);

        return $this->then($c, $f);
    }

    /**
     * Whether a test holds (an `if`'s, an `elif`'s, a `while`'s): a test on a line of its own (an elif, a while's
     * after its first pass) tells that line first, so an error in it names it.
     */
    protected static function holds(Context $c, Frame $f, Expression $test, ?int $line): bool
    {
        return ($line === null || $c->on($line)) && Ops::truthy($test->value($c, $f));
    }

    /** The statement's own work, once its line is told. */
    abstract protected function then(Context $c, Frame $f): int;
}
