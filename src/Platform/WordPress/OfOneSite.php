<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

/**
 * What WordPress calls back for the shop: a hook, a block's render, a route, a scheduled task. It is registered
 * once a process, by the container the plugin booted with, and may be called while the process is on another site
 * of a network. So it runs through SiteKernels::onProcessSite(), on the shop of the site the process is on then,
 * and says which site its own container is for.
 */
interface OfOneSite
{
    /** The site its container was made for. */
    public function site(): int;
}
