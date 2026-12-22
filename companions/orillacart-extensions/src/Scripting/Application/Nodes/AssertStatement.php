<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;

/** `assert test, message`: a failure when the test does not hold. */
final readonly class AssertStatement extends Line
{
    public function __construct(At $at, private Expression $test, private ?Expression $message)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        $holds = $this->test->value($c, $f);
        Ops::assert($holds, $this->message === null ? null : $this->message->value($c, $f), $this->at->line);

        return self::NEXT;
    }
}
