<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * An extension's HTML on one of the shop's pages (a slot, its page, its block) inside a box of the shop's, which
 * paints nothing outside itself (`contain: paint`) and keeps what is inside it in its own layer (`isolation`).
 * Which CSS an extension may write is an allow-list (PlainHtml), but what a box paints is not only its own
 * size: a parent of no height, an inline element's padding, a shadow's spread, a box wider than its column
 * overflow onto the checkout's fields, and an opacity lifts them over them as a fake form (PLAN 964). Clipped
 * here, whatever it writes stays inside the space it was given.
 */
final class ExtensionBox
{
    public static function around(string $html, string $extension): string
    {
        if (trim($html) === '') {
            return $html;
        }

        return '<div class="orillacart-extension" data-orillacart-extension="' . htmlspecialchars($extension, \ENT_QUOTES) . '" style="contain: paint; isolation: isolate">' . $html . '</div>';
    }
}
