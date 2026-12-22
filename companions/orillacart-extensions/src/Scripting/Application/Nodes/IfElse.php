<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/** `if … elif … else`: an elif's test is on its own line, which an error in it names. */
final readonly class IfElse extends Line
{
    /** @param list<array{0: Expression, 1: int, 2: Block}> $branches each test, its line and its block */
    public function __construct(At $at, private array $branches, private ?Block $else)
    {
        parent::__construct($at);
    }

    protected function then(Context $c, Frame $f): int
    {
        foreach ($this->branches as $index => [$test, $line, $block]) {
            if (self::holds($c, $f, $test, $index === 0 ? null : $line)) {
                return $block->run($c, $f);
            }
        }

        return $this->else === null ? self::NEXT : $this->else->run($c, $f);
    }
}
