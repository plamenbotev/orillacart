<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/** A page of the shop's as it is kept: the mark of what was read of it, and a change that loses nothing of it. */
final class SavedPage
{
    /** Stands for the page's title and text, so that a change is made on what was read. */
    public static function mark(\WP_Post $page): string
    {
        return substr(hash('sha256', $page->post_title . "\n" . $page->post_content), 0, 16);
    }

    /**
     * @param string $read the tool that gives the mark
     *
     * @throws \InvalidArgumentException when the page is not as it was read
     */
    public static function mustBe(\WP_Post $page, string $was, string $read): void
    {
        if (!hash_equals(self::mark($page), $was)) {
            throw new \InvalidArgumentException("The page \"{$page->post_title}\" has changed since it was read, perhaps in the editor: read it again with {$read}, and make the change on that. Its \"was\" goes with the change.");
        }
    }

    /**
     * Saves the text as it is given, or not at all: WordPress takes out of the whole page what the one who saves may not
     * write, such as a map the owner put beside the part that changes.
     *
     * @throws \InvalidArgumentException
     */
    public static function save(int $id, string $content): void
    {
        $saved = sanitize_post_field('post_content', wp_slash($content), $id, 'db');
        if (!\is_string($saved) || wp_unslash($saved) !== $content) {
            throw new \InvalidArgumentException('The page holds code only a person may save: make this change in the editor.');
        }
        $updated = wp_update_post(wp_slash(['ID' => $id, 'post_content' => $content]), true);
        if ($updated instanceof \WP_Error) {
            throw new \InvalidArgumentException($updated->get_error_message());
        }
    }
}
