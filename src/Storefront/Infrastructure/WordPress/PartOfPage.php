<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * Marks a part of a page the shop's script draws anew by itself after a change (assets/storefront/dom.ts), so what
 * the owner put beside it stays as it is. A part with nothing to show is there still, empty, and the styles hide
 * it: the script fills it once it has something.
 */
final class PartOfPage
{
    public static function of(string $name, string $html): string
    {
        return \sprintf('<div class="orillacart-part" data-orillacart-part="%s">%s</div>', esc_attr($name), trim($html));
    }
}
