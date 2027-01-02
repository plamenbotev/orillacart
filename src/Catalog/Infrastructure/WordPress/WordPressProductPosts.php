<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\Dto\ProductPost;
use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Application\SafePublishing;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\AskBeforeDeletingProducts;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductIdentifiers;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\SafetyMeta;
use OrillaCart\Shared\WordPress\WordPressIds;

/**
 * Products' posts for the products file: a batch's posts in one query, their terms primed with them; and the
 * import's changes to them. WordPress takes the slashes off what it is given to save, so what goes to it is
 * slashed first: a backslash in a description stays.
 */
final readonly class WordPressProductPosts implements ProductPosts
{
    public function of(array $ids): array
    {
        $ids = WordPressIds::only($ids);
        if ($ids === []) {
            return [];
        }
        $posts = get_posts(['post_type' => ProductPostType::NAME, 'post_status' => 'any', 'include' => $ids, 'numberposts' => \count($ids), 'update_post_term_cache' => true]);
        $found = [];
        foreach ($posts as $post) {
            if (!$post instanceof \WP_Post) {
                continue;
            }
            $found[$post->ID] = new ProductPost(
                $post->post_status,
                $post->post_content,
                $post->post_excerpt,
                self::paths($post->ID, ProductCategoryTaxonomy::NAME),
                self::names($post->ID, ProductBrandTaxonomy::NAME),
                self::names($post->ID, ProductTagTaxonomy::NAME),
                ProductIdentifiers::gtinOf($post->ID),
                ProductIdentifiers::mpnOf($post->ID),
                SafetyMeta::warningsOf($post->ID),
                array_values(array_filter(array_map(wp_get_attachment_url(...), SafetyMeta::filesOf($post->ID)), \is_string(...))),
            );
        }

        return $found;
    }

    public function create(string $name, string $status): int
    {
        $id = wp_insert_post(wp_slash(['post_type' => ProductPostType::NAME, 'post_title' => $name, 'post_status' => $status]), true);
        if ($id instanceof \WP_Error) {
            throw new \RuntimeException($id->get_error_message());
        }

        return $id;
    }

    public function change(int $id, ProductPostChange $change): void
    {
        $post = array_filter([
            'post_title' => $change->name,
            'post_status' => $change->status,
            'post_content' => $change->description,
            'post_excerpt' => $change->shortDescription,
        ], static fn(?string $value): bool => $value !== null);
        foreach ([ProductIdentifiers::GTIN => $change->barcode, ProductIdentifiers::MPN => $change->partNumber, SafetyMeta::WARNINGS => $change->warnings] as $key => $value) {
            if ($value !== null) {
                update_post_meta($id, $key, wp_slash($value));
            }
        }
        if ($change->categories !== null) {
            wp_set_object_terms($id, array_map(self::category(...), $change->categories), ProductCategoryTaxonomy::NAME);
        }
        if ($change->brands !== null) {
            wp_set_object_terms($id, array_map(self::term(...), $change->brands), ProductBrandTaxonomy::NAME);
        }
        if ($change->tags !== null) {
            wp_set_object_terms($id, array_map(self::term(...), $change->tags), ProductTagTaxonomy::NAME);
        }
        if ($change->safetyFiles !== null) {
            update_post_meta($id, SafetyMeta::FILES, array_map(self::fileOf(...), $change->safetyFiles));
        }
        // Last: whether it may be published goes by its brands and categories too (KeepUnsafeProductsDrafts).
        if ($post !== []) {
            $updated = wp_update_post(wp_slash(['ID' => $id] + $post), true);
            if ($updated instanceof \WP_Error) {
                throw new \RuntimeException($updated->get_error_message());
            }
        }
        if ($change->status === 'publish' && get_post_status($id) !== 'publish') {
            throw new CatalogRuleViolation(SafePublishing::MESSAGE, SafePublishing::REFUSED);
        }
    }

    public function delete(int $id): void
    {
        // Only what the shop made a moment ago and could not finish: no add-on is asked.
        AskBeforeDeletingProducts::unasked(static fn() => wp_delete_post($id, true));
    }

    public function trash(int $id): void
    {
        if (get_post_type($id) !== ProductPostType::NAME || wp_trash_post($id) === false) {
            throw new \InvalidArgumentException(\sprintf('Product %d could not be moved to the trash.', $id));
        }
    }

    public function asUser(?int $userId, \Closure $work, bool $cleaned = true): mixed
    {
        $was = get_current_user_id();
        // WordPress decides by the user alone whether their HTML is cleaned (kses_init, on set_current_user).
        wp_set_current_user($userId ?? 0);
        if ($cleaned) {
            kses_init_filters();
        }
        try {
            return $work();
        } finally {
            wp_set_current_user($was);
        }
    }

    /** The PDF file of the media library at the address. */
    private static function fileOf(string $url): int
    {
        $id = attachment_url_to_postid($url);
        if ($id === 0 || get_post_mime_type($id) !== 'application/pdf') {
            throw new \InvalidArgumentException(\sprintf('safety_files: "%s" is no PDF file of the media library. Upload it first, and give its address there.', $url));
        }

        return $id;
    }

    /** A brand or tag by name, made where missing; its name slashed for WordPress, which unslashes it. */
    private static function term(string $name): string
    {
        return wp_slash($name);
    }

    /** The category a path names (TermNames), made with its parents where missing. */
    public static function category(string $path): int
    {
        $parent = 0;
        foreach (TermNames::names($path) as $name) {
            $found = term_exists(wp_slash($name), ProductCategoryTaxonomy::NAME, $parent);
            if (!\is_array($found)) {
                $found = wp_insert_term(wp_slash($name), ProductCategoryTaxonomy::NAME, ['parent' => max(0, $parent)]);
                if ($found instanceof \WP_Error) {
                    throw new \RuntimeException($found->get_error_message());
                }
            }
            $parent = (int) $found['term_id'];
        }

        return $parent;
    }

    /** @return list<string> */
    private static function names(int $id, string $taxonomy): array
    {
        $terms = get_the_terms($id, $taxonomy);

        return \is_array($terms) ? array_values(array_map(self::name(...), $terms)) : [];
    }

    /** @return list<string> each category with its parents: "Lighting > Desk lamps" */
    private static function paths(int $id, string $taxonomy): array
    {
        $terms = get_the_terms($id, $taxonomy);
        if (!\is_array($terms)) {
            return [];
        }

        return array_values(array_map(self::path(...), $terms));
    }

    /** A category with those above it, as TermNames writes a path: "Lighting > Desk lamps". */
    public static function path(\WP_Term $term): string
    {
        $names = [self::name($term)];
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $ancestor) {
            $parent = get_term($ancestor, $term->taxonomy);
            if ($parent instanceof \WP_Term) {
                array_unshift($names, self::name($parent));
            }
        }

        return TermNames::path($names);
    }

    /**
     * The term's name as it was given: WordPress keeps "Tables & Chairs" as "Tables &amp; Chairs" (pre_term_name),
     * and finds it by either.
     */
    public static function name(\WP_Term $term): string
    {
        return wp_specialchars_decode($term->name, \ENT_QUOTES);
    }
}
