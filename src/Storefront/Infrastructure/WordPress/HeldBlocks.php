<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/** Which blocks a post's content holds, its synced patterns' among them. */
final readonly class HeldBlocks
{
    /** A synced pattern in a post's content, by the post that holds its blocks. */
    private const string PATTERN = '/<!-- wp:(?:core\/)?block \{.*?"ref":(\d+)/s';

    /**
     * @param list<string> $blocks any of these
     * @param list<int>    $within the synced patterns this content is in, so one that holds itself ends
     */
    public static function any(array $blocks, string $content, array $within = []): bool
    {
        if (array_any($blocks, static fn(string $block): bool => has_block($block, $content))) {
            return true;
        }
        preg_match_all(self::PATTERN, $content, $found);
        foreach (array_diff(array_map(intval(...), $found[1]), $within) as $id) {
            $pattern = get_post($id);
            if ($pattern instanceof \WP_Post && self::any($blocks, $pattern->post_content, [...$within, $id])) {
                return true;
            }
        }

        return false;
    }
}
