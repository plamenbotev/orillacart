<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;

/** `while test`: the test runs again after each pass, so an error in it is at its line, not at the body's last. */
final readonly class WhileLoop extends Line
{
    public function __construct(At $at, private Expression $test, private Block $body)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        while (self::holds($c, $f, $this->test, $this->at->line)) {
            $c->step();
            $done = $this->body->run($c, $f);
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
