<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

/**
 * The transactions open on one database handle, outermost first, each with the work waiting for it to end: what
 * runs only if it is kept, and what runs whatever its outcome (AfterCommit).
 */
final class WaitingWork
{
    /** @var list<array{kept: list<\Closure(): void>, ended: list<\Closure(): void>, last: array<string, array{write: \Closure, all: list<mixed>}>}> */
    public array $open = [];
}
