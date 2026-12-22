<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;
use OrillaCartExtensions\Scripting\Domain\Ops;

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
