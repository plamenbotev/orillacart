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

    /** A group that the shop's styles know by its class. */
    public static function group(string $class, string $inside): string
    {
        return "<!-- wp:group {\"className\":\"{$class}\"} -->\n<div class=\"wp-block-group {$class}\">{$inside}</div>\n<!-- /wp:group -->";
    }
}
