<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Platform\Twig\ScriptFreeHtml;
use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\HtmlCleaner;

/**
 * An extension's block or email HTML: what a post may hold (kses), and of that only what an extension's template
 * may print (ScriptFreeHtml): its own data attributes, ids and field names, balanced, no shortcode. kses alone
 * keeps any `data-*` (WordPress's Interactivity directives among them), leaves a stray `</div>` to close the
 * shop's markup and lets `[audio …]` run once the page's content is searched for shortcodes.
 */
final readonly class KsesHtmlCleaner implements HtmlCleaner
{
    public function clean(string $html, ?string $extension = null, bool $part = false, ?Addresses $within = null): string
    {
        return ScriptFreeHtml::clean(wp_kses_post($html), $extension, $part, $within);
    }

    public function template(string $html, string $extension, bool $part = false, ?Addresses $within = null): string
    {
        return ScriptFreeHtml::clean($html, $extension, $part, $within);
    }
}
