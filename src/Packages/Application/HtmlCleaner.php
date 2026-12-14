<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

/** Makes HTML a script rendered safe for the storefront: scripts, handlers and the like taken out. */
interface HtmlCleaner
{
    /** `$extension` is whose HTML it is: its own data attributes (`data-x-<id>…`) stay, no other's. */
    public function clean(string $html, ?string $extension = null): string;
}
