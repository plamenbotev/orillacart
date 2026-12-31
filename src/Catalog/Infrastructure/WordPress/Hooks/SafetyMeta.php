<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Hooks;

use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * A product's warnings and its instruction files (design 96), in post meta the editor sets through the REST API: each
 * translation's on its own post, in its language. The warnings are plain text; the files are PDFs of the media
 * library, and nothing else is one.
 */
#[AsHook('init', priority: 20)]
final readonly class SafetyMeta
{
    public const string WARNINGS = 'orillacart_safety_warnings';
    public const string FILES = 'orillacart_safety_files';
    private const int MOST_FILES = 20;

    public static function warningsOf(int $postId): string
    {
        $warnings = get_post_meta($postId, self::WARNINGS, true);

        return \is_string($warnings) ? trim($warnings) : '';
    }

    /** @return list<int> the files' ids in the media library, those gone or not PDFs left out */
    public static function filesOf(int $postId): array
    {
        return self::pdfs(get_post_meta($postId, self::FILES, true));
    }

    public function __invoke(): void
    {
        $edit = static fn(bool $allowed, string $key, int $postId): bool => current_user_can('edit_post', $postId);
        register_post_meta(ProductPostType::NAME, self::WARNINGS, [
            'type' => 'string',
            'single' => true,
            'default' => '',
            'show_in_rest' => ['schema' => ['type' => 'string', 'maxLength' => SafetyWords::MOST]],
            'auth_callback' => $edit,
            'sanitize_callback' => static fn(mixed $value): string => \is_string($value) ? mb_substr(sanitize_textarea_field($value), 0, SafetyWords::MOST) : '',
        ]);
        register_post_meta(ProductPostType::NAME, self::FILES, [
            'type' => 'array',
            'single' => true,
            'default' => [],
            'show_in_rest' => ['schema' => ['type' => 'array', 'maxItems' => self::MOST_FILES, 'items' => ['type' => 'integer', 'minimum' => 1]]],
            'auth_callback' => $edit,
            'sanitize_callback' => self::pdfs(...),
        ]);
    }

    /** @return list<int> */
    private static function pdfs(mixed $ids): array
    {
        $found = [];
        foreach (\is_array($ids) ? $ids : [] as $id) {
            if (is_numeric($id) && get_post_mime_type((int) $id) === 'application/pdf' && !\in_array((int) $id, $found, true)) {
                $found[] = (int) $id;
            }
        }

        return \array_slice($found, 0, self::MOST_FILES);
    }
}
