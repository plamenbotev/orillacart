<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallRefused;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Infrastructure\Descriptions\ToldValues;
use OrillaCart\Assistant\Infrastructure\Descriptions\Words;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * What of the catalog customers will read: a product that goes on sale or changes while they see it, with its texts,
 * terms and pictures as they will be, and a category saved, with what each part was.
 */
final readonly class ProductPublishDescription implements CallDescription
{
    private const array STATES = ['publish' => 'on sale', 'private' => 'private', 'draft' => 'a draft', 'pending' => 'waiting for review', 'future' => 'scheduled', 'trash' => 'in the trash'];

    public function __construct(
        private ToldValues $values,
        private WordPressToolSource $source,
        private WrittenBlocks $blocks,
    ) {}

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        return match ($tool->name) {
            'publish_product' => $this->product($arguments),
            'save_category' => $this->category($arguments),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function product(array $arguments): ?string
    {
        $post = get_post(Words::int($arguments, 'id') ?? 0);
        if (!$post instanceof \WP_Post || $post->post_type !== ProductPostType::NAME) {
            return null;
        }
        $status = \is_string($arguments['status'] ?? null) ? $arguments['status'] : null;
        $becomes = WordPressToolSource::shownAs($status, $post->post_status) ?? $post->post_status;
        $name = Words::quoted($post->post_title);
        $lines = [$becomes === $post->post_status
            ? "Changes the product {$name}, which is " . (self::STATES[$becomes] ?? $becomes) . ' and stays so.'
            : "The product {$name} is " . (self::STATES[$post->post_status] ?? $post->post_status) . ' and becomes ' . (self::STATES[$becomes] ?? $becomes) . '.'];
        // On its way to customers it is read whole: a draft was changed without asking.
        $whole = $becomes !== 'draft' && $becomes !== $post->post_status;
        $now = $this->source->texts($post);
        foreach (['name', 'categories', 'brands', 'tags', 'image_ids', 'safety_warnings'] as $field) {
            $given = \array_key_exists($field, $arguments);
            $value = $given ? $arguments[$field] : $now[$field];
            $changes = $given && !ToldValues::same($value, $now[$field]);
            if ($whole || $changes) {
                $lines[] = '• ' . ToldValues::label($field) . ': ' . ($changes ? $this->values->was($field, self::pictures($field, $now[$field])) . ' → ' : '') . $this->values->told($field, self::pictures($field, $value));
            }
        }
        foreach (['short_description' => $post->post_excerpt, 'description' => $post->post_content] as $field => $was) {
            try {
                $text = \is_string($arguments[$field] ?? null) ? $this->blocks->page($arguments[$field], $was) : $was;
            } catch (\InvalidArgumentException $e) {
                throw new CallRefused($e->getMessage(), previous: $e);
            }
            if ($whole || $text !== $was) {
                $lines[] = 'Its ' . ToldValues::label($field) . ', all of it:' . (trim($text) === '' ? ' none' : "\n" . WrittenBlocks::told($text));
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function category(array $arguments): ?string
    {
        $id = Words::int($arguments, 'id');
        $term = $id === null ? null : get_term($id, ProductCategoryTaxonomy::NAME);
        if ($id !== null && !$term instanceof \WP_Term) {
            return null;
        }
        $now = $term instanceof \WP_Term ? WordPressToolSource::category($term) : [];
        $lines = [$term instanceof \WP_Term ? 'Changes the category ' . Words::quoted($term->name) . '.' : 'Adds the category ' . Words::quoted(Words::string($arguments, 'name')) . '.'];
        foreach (array_diff_key($arguments, ['id' => true]) as $field => $value) {
            $was = $now[$field] ?? null;
            if ($now === [] || !ToldValues::same($value, $was)) {
                $lines[] = '• ' . ToldValues::label($field) . ': ' . ($now === [] ? '' : $this->values->was($field, self::pictures($field, $was)) . ' → ') . $this->values->told($field, self::pictures($field, self::parent($field, $value)));
            }
        }

        return implode("\n", $lines);
    }

    private static function parent(string $field, mixed $value): mixed
    {
        $term = $field === 'parent' && \is_int($value) && $value > 0 ? get_term($value, ProductCategoryTaxonomy::NAME) : null;

        return $term instanceof \WP_Term ? WordPressProductPosts::name($term) : $value;
    }

    /** Pictures by their address, which the owner can open. */
    private static function pictures(string $field, mixed $value): mixed
    {
        $address = static function (mixed $id): mixed {
            $url = \is_int($id) && $id > 0 ? wp_get_attachment_url($id) : false;

            return $url === false ? $id : $url;
        };

        return match ($field) {
            'image_ids' => \is_array($value) ? array_map($address, $value) : $value,
            'thumbnail_id' => $address($value),
            default => $value,
        };
    }
}
