<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

/** Makes HTML a script rendered safe for the storefront: scripts, handlers and the like taken out. */
interface HtmlCleaner
{
    /**
     * `$extension` is whose HTML it is: its own data attributes (`data-x-<id>…`) stay, no other's. A `$part` is put
     * into other HTML and cleaned again with it: a list's items may stand alone in it.
     */
    public function clean(string $html, ?string $extension = null, bool $part = false): string;

    /**
     * What an extension's own template printed (design 83), cleaned as a template's: the same allow-list, with the
     * data scripts a template may hold (`<script type="application/json">`, written anew) kept. HTML from elsewhere
     * goes through clean() first, as a value the template is handed.
     */
    public function template(string $html, string $extension, bool $part = false): string;
}
