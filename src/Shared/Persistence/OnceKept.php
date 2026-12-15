<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence;

/**
 * Work that waits until the database keeps what the transaction did: run when the outermost transaction commits,
 * dropped with one that rolls back, and run at once outside any transaction.
 */
interface OnceKept
{
    /**
     * @param \Closure(): void $work
     */
    public function defer(\Closure $work): void;
}
