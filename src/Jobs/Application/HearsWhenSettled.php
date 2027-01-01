<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/**
 * A handler told each time its jobs were settled, as the search index is ready once none is left: asked before, two
 * workers on the last jobs would each see the other's still running.
 */
interface HearsWhenSettled
{
    public function settled(): void;
}
