<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

use OrillaCart\Shared\Domain\Text;

/** What a cleaning leaves out and why, by its line. */
final readonly class LeftOut
{
    public function __construct(
        public int $line,
        public Text $why,
        public bool $runs = false,
    ) {}
}
