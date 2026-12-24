<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallRefused;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * Publishing a page or taking it down, as the page it is: its title, and whether its title or text changes too,
 * with the whole new text.
 */
final readonly class PagePublishDescription implements CallDescription
{
    public function __construct(private WrittenBlocks $blocks) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        if ($tool->name !== 'publish_page') {
            return null;
        }
        $id = \is_int($arguments['id'] ?? null) ? $arguments['id'] : 0;
        $post = get_post($id);
        if (!$post instanceof \WP_Post || $post->post_type !== 'page') {
            return null;
        }
        $title = \is_string($arguments['title'] ?? null) ? $arguments['title'] : $post->post_title;
        $lines = [($arguments['publish'] ?? true) === false
            ? "Takes the page \"{$title}\" back to a draft: customers no longer see it."
            : "Puts the page \"{$title}\" live for customers (" . get_permalink($post) . ').'];
        if (\is_string($arguments['title'] ?? null) && $arguments['title'] !== $post->post_title) {
            $lines[] = "Its title changes from \"{$post->post_title}\".";
        }
        try {
            $content = \is_string($arguments['content'] ?? null) ? $this->blocks->page($arguments['content'], $post->post_content) : $post->post_content;
        } catch (\InvalidArgumentException $e) {
            throw new CallRefused($e->getMessage(), previous: $e);
        }
        if ($content !== $post->post_content || (($arguments['publish'] ?? true) !== false && $post->post_status !== 'publish')) {
            // All of it, as it will be saved: the owner says yes to what customers will read, not to its start, nor to a
            // draft that was changed without asking.
            $lines[] = 'With this text, all of it:' . "\n" . WrittenBlocks::told($content);
        }

        return implode("\n", $lines);
    }
}
