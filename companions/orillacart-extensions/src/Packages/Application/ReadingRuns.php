<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * Whether the scripts running now run for something the shop was told only reads (a tool listed as reading, a GET
 * route run as a tool). What such a run sets off runs so too: a quote it asks for prices with the extension's own
 * shipping method, which is another run, and would otherwise write for it.
 */
final class ReadingRuns
{
    private int $depth = 0;

    /** @return bool whether a run that only reads was under way already */
    public function enter(bool $onlyReads): bool
    {
        $within = $this->depth > 0;
        if ($onlyReads || $within) {
            ++$this->depth;
        }

        return $within;
    }

    public function leave(bool $onlyReads): void
    {
        if ($onlyReads && $this->depth > 0) {
            --$this->depth;
        }
    }
}
