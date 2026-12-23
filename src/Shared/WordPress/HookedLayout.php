<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * A default layout (HoldsBlocks) with the blocks that take their place in it by themselves, WordPress's block hooks:
 * WordPress puts them into a page's own content and into templates, and knows nothing of what a block holds by
 * default.
 */
final class HookedLayout
{
    /** As a page shows it. */
    public static function shown(string $layout): string
    {
        return self::hooked($layout, 'insert_hooked_blocks');
    }

    /**
     * As the editor starts from it. Each block is marked with those that stand beside it, so that one the owner then
     * takes out is not put back.
     */
    public static function edited(string $layout): string
    {
        return self::hooked($layout, 'insert_hooked_blocks_and_set_ignored_hooked_blocks_metadata');
    }

    /**
     * @param callable-string $how
     */
    private static function hooked(string $layout, string $how): string
    {
        // What WordPress gives a pattern's: the layout is no post's.
        return get_hooked_blocks() === [] ? $layout : apply_block_hooks_to_content($layout, ['name' => 'orillacart/layout', 'content' => $layout], $how);
    }
}
