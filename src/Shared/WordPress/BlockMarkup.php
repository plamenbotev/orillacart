<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/** Blocks as a page's content writes them, for the default layouts (HoldsBlocks). */
final class BlockMarkup
{
    /** Blocks that hold nothing and have no settings, one after another. */
    public static function of(string ...$names): string
    {
        return implode("\n", array_map(static fn(string $name): string => "<!-- wp:{$name} /-->", $names));
    }

    /** Blocks their page cannot do without: the editor does not let them be removed. */
    public static function needed(string ...$names): string
    {
        return implode("\n", array_map(static fn(string $name): string => "<!-- wp:{$name} {\"lock\":{\"remove\":true}} /-->", $names));
    }

    /**
     * What the shopper goes through, and beside it the slip (design 89): what is bought, what it comes to, and the way
     * on, in sight while the rest is scrolled; under it on a phone.
     */
    public static function besideSlip(string $main, string $slip): string
    {
        return <<<HTML
            <!-- wp:columns {"className":"orillacart-beside-slip"} -->
            <div class="wp-block-columns orillacart-beside-slip"><!-- wp:column {"width":"60%"} -->
            <div class="wp-block-column" style="flex-basis:60%">{$main}</div>
            <!-- /wp:column -->

            <!-- wp:column {"width":"40%","className":"orillacart-slip"} -->
            <div class="wp-block-column orillacart-slip" style="flex-basis:40%">{$slip}</div>
            <!-- /wp:column --></div>
            <!-- /wp:columns -->
            HTML;
    }

    /** A group that the shop's styles know by its class. */
    public static function group(string $class, string $inside): string
    {
        return "<!-- wp:group {\"className\":\"{$class}\"} -->\n<div class=\"wp-block-group {$class}\">{$inside}</div>\n<!-- /wp:group -->";
    }
}
