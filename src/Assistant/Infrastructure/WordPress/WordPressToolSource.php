<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Assistant\Application\InputSchemas;
use OrillaCart\Assistant\Application\ToolSource;
use OrillaCart\Assistant\Infrastructure\ToolCallLog;
use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\CategoryLayout;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\CategoryOrder;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\CategoryThumbnail;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductGallery;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * Tools for what WordPress keeps of the shop rather than the shop's own tables: a product's post (name, texts,
 * categories, brands, tags, pictures), the categories, the media library's images; the shop's own pages (PageTools);
 * the templates of its product and category pages (TemplateTools); and the parts of its cart, checkout and account
 * (LayoutTools). The commerce side of a product (price, stock, shipping) is the route tools' (show_product, save_product).
 * A change is written into the change log as the assistant's, as a route's would be.
 */
final readonly class WordPressToolSource implements ToolSource
{
    public const string AREA = 'WordPress';

    private const array STATUSES = ['publish', 'draft', 'pending', 'private'];
    /** The states of a product customers do not see, which change_product_content may give and change. */
    private const array HIDDEN = ['draft', 'pending'];
    /** The states publish_product gives a product. */
    private const array SHOWN = ['publish', 'private', 'draft'];

    public function __construct(
        private ProductPosts $posts,
        private ToolFiles $files,
        private ToolCallLog $calls,
        private ProductTranslations $translations,
        private ContentLanguages $languages,
        private PageTools $pages,
        private TemplateTools $templates,
        private LayoutTools $layouts,
        private WrittenBlocks $blocks,
    ) {}

    public function tools(): array
    {
        $id = ['type' => 'integer', 'minimum' => 1];
        $texts = [
            'name' => ['description' => 'The product\'s name.', 'type' => 'string', 'minLength' => 1, 'maxLength' => 200],
            'description' => ['description' => 'The long description, HTML allowed.', 'type' => 'string', 'maxLength' => 65535],
            'short_description' => ['description' => 'The short description shown beside the price.', 'type' => 'string', 'maxLength' => 5000],
            'categories' => ['description' => 'Its categories, each as its path ("Lighting > Desk lamps"); a missing one is made. Replaces the categories it had.', 'type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 400], 'maxItems' => 50],
            'brands' => ['description' => 'Its brands by name; replaces the ones it had.', 'type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'maxItems' => 20],
            'tags' => ['description' => 'Its tags by name; replaces the ones it had.', 'type' => 'array', 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200], 'maxItems' => 50],
            'safety_warnings' => ['description' => 'The warnings its page shows, plain text, as they are on the product or its box; never made up. Who made it is save_product\'s maker_id.', 'type' => 'string', 'maxLength' => SafetyWords::MOST],
            'image_ids' => ['description' => 'Its pictures from the media library (upload_image gives an id): the first is the main picture, the rest the gallery. Replaces the ones it had.', 'type' => 'array', 'items' => $id, 'maxItems' => 50],
        ];

        return [
            self::tool('find_products', 'Find products', 'Products by words in their name or text, status or category, a page at a time, with their categories and main picture; nothing changes. show_product gives one\'s price, stock and variations.', [
                'search' => ['description' => 'Words in the name or text.', 'type' => 'string', 'maxLength' => 200],
                'status' => ['description' => 'Only products in this state; all but the trash when left out.', 'enum' => [...self::STATUSES, 'trash']],
                'category' => ['description' => 'Only products in this category, by its id.', 'type' => 'integer', 'minimum' => 1],
                'page' => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
                'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
            ], [], true, capability: Capability::VIEW_CATALOG),
            self::tool('create_product', 'Create product', 'Makes a product as a draft, hidden from customers: its name, texts, categories, brands, tags and pictures. Then set its price, stock and shipping with save_product, and put it on sale with publish_product.', $texts, ['name'], false, unasked: 'a draft product nobody but the shop sees; publish_product, which asks, puts it on sale', capability: Capability::CATALOG),
            self::tool('change_product_content', 'Change product content', 'Changes the name, texts, categories, brands, tags or pictures of a product that is a draft, pending review or in the trash; what is left out stays. status draft restores one from the trash. A product on sale or private changes, or is taken off sale, with publish_product. Price, stock and shipping are save_product\'s.', ['id' => $id, 'status' => ['description' => 'draft keeps it hidden, or restores it from the trash; pending marks it for review.', 'enum' => self::HIDDEN]] + $texts, ['id'], false, unasked: 'a product nobody but the shop sees; publish_product, which asks, changes one customers see', capability: Capability::CATALOG),
            self::tool('publish_product', 'Publish product', 'Puts a product on sale for customers (publish), makes it private, or takes it back to a draft, with new texts, categories, brands, tags or pictures if given. Changing what a product on sale, a private or a scheduled one says is this too: leave status out and it stays as it is.', ['id' => $id, 'status' => ['description' => 'publish puts it on sale; private shows it only to the shop; draft takes it off sale. Left out, a draft goes on sale, and a product on sale, a private or a scheduled one keeps its state.', 'enum' => self::SHOWN]] + $texts, ['id'], false, Tool::PUBLISHING, capability: Capability::CATALOG),
            self::tool('trash_product', 'Trash product', 'Moves a product to the trash: it is no longer sold or shown; placed orders keep it. It can be restored with change_product_content, status draft.', ['id' => $id], ['id'], false, Tool::DELETING, capability: Capability::CATALOG),
            self::tool('list_categories', 'List categories', 'The product categories, each with its parent, order, layout, picture and how many products it has; nothing changes.', [], [], true, capability: Capability::VIEW_CATALOG),
            self::tool('list_brands', 'List brands', 'The product brands, each with its parent and how many products it has: their ids go into price rules, coupons and filters; nothing changes.', [], [], true, capability: Capability::VIEW_CATALOG),
            self::tool('save_category', 'Save category', 'Adds a product category, or changes one when id is given: its name, parent, description, place in the order, layout and picture.', [
                'id' => $id + ['description' => 'The category to change; left out, one is added.'],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'parent' => ['description' => 'The parent category\'s id; 0 for none.', 'type' => 'integer', 'minimum' => 0],
                'description' => ['type' => 'string', 'maxLength' => 5000],
                'order' => ['description' => 'Its place among its siblings: lower comes first.', 'type' => 'integer'],
                'layout' => ['description' => 'How its products are shown; empty for the shop\'s default.', 'enum' => ['', ...CategoryLayout::LAYOUTS]],
                'thumbnail_id' => ['description' => 'Its picture from the media library; 0 for none.', 'type' => 'integer', 'minimum' => 0],
            ], ['name'], false, capability: Capability::CATALOG),
            self::tool('delete_category', 'Delete category', 'Deletes a product category; its products stay, in their other categories.', ['id' => $id], ['id'], false, Tool::DELETING, capability: Capability::CATALOG),
            self::tool('upload_image', 'Upload image', 'Puts a picture into the media library, from base64 or an address the shop fetches, and answers with its id for create_product, change_product_content and save_category.', InputSchemas::FILE + [
                'alt' => ['description' => 'What the picture shows, for people who cannot see it.', 'type' => 'string', 'maxLength' => 500],
            ], ['file_name'], false, unasked: 'a picture in the media library, shown nowhere until a product, category or page has it', capability: Capability::CATALOG),
            ...$this->pages->tools(),
            ...$this->templates->tools(),
            ...$this->layouts->tools(),
        ];
    }

    public function run(ToolDefinition $tool, array $arguments, Caller $caller): ToolOutcome
    {
        return $this->calls->around($tool, $arguments, $caller, fn(): ToolOutcome => $this->answer($tool, $arguments));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function answer(ToolDefinition $tool, array $arguments): ToolOutcome
    {
        try {
            return ToolOutcome::done(match ($tool->name) {
                'find_products' => $this->findProducts($arguments),
                'create_product' => $this->createProduct($arguments),
                'change_product_content' => $this->changeProduct($arguments, false),
                'publish_product' => $this->changeProduct($arguments, true),
                'trash_product' => $this->trashProduct($arguments),
                'list_categories' => $this->categories(),
                'list_brands' => $this->brands(),
                'save_category' => $this->saveCategory($arguments),
                'delete_category' => $this->deleteCategory($arguments),
                'upload_image' => $this->uploadImage($arguments),
                default => $this->pages->answer($tool->name, $arguments) ?? $this->templates->answer($tool->name, $arguments) ?? $this->layouts->answer($tool->name, $arguments) ?? throw new \InvalidArgumentException("The shop has no tool {$tool->name}."),
            });
        } catch (\InvalidArgumentException $e) {
            return ToolOutcome::refused($e->getMessage());
        }
    }

    /**
     * The products' tools ask for the right the catalog's screens and WordPress's own product editor ask for; one that
     * names none is a full manager's.
     *
     * @param array<string, array<string, mixed>> $properties
     * @param list<string>                        $required
     */
    public static function tool(string $name, string $title, string $description, array $properties, array $required, bool $readOnly, ?string $risk = null, ?string $unasked = null, string $capability = Capability::MANAGE_SHOP): ToolDefinition
    {
        $schema = $properties === [] ? ['type' => 'object'] : ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        $schema['additionalProperties'] = false;

        return new ToolDefinition($name, $title, $description, $schema, $readOnly, !$readOnly && $risk !== null, $readOnly, $risk, self::AREA, $capability, unasked: $unasked);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function findProducts(array $arguments): array
    {
        $status = ToolArguments::optionalString($arguments, 'status');
        $query = [
            'post_type' => ProductPostType::NAME,
            'post_status' => $status ?? ['publish', 'draft', 'pending', 'private', 'future'],
            'posts_per_page' => min(100, max(1, ToolArguments::optionalInt($arguments, 'per_page') ?? 20)),
            'paged' => max(1, ToolArguments::optionalInt($arguments, 'page') ?? 1),
            'orderby' => 'title',
            'order' => 'ASC',
        ];
        $search = ToolArguments::optionalString($arguments, 'search');
        if ($search !== null && $search !== '') {
            $query['s'] = $search;
        }
        $category = ToolArguments::optionalInt($arguments, 'category');
        if ($category !== null) {
            $query['tax_query'] = [['taxonomy' => ProductCategoryTaxonomy::NAME, 'field' => 'term_id', 'terms' => [$category]]];
        }
        $found = new \WP_Query($query);
        $products = [];
        foreach (\is_array($found->posts) ? $found->posts : [] as $post) {
            if ($post instanceof \WP_Post) {
                $products[] = $this->product($post);
            }
        }

        return ['products' => $products, 'total' => $found->found_posts, 'pages' => $found->max_num_pages];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function createProduct(array $arguments): array
    {
        $name = ToolArguments::requiredString($arguments, 'name', 200);
        $images = self::images($arguments);
        $change = $this->change($arguments, null);
        $id = $this->posts->create($name, 'draft');
        $this->posts->change($id, $change);
        if ($images !== null) {
            self::setImages($id, $images);
        }

        return $this->productOf($id) + ['next' => 'Set its price, stock and shipping with save_product.'];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function changeProduct(array $arguments, bool $publishing): array
    {
        $id = self::productId($arguments);
        $images = self::images($arguments);
        if (isset($arguments['name'])) {
            ToolArguments::requiredString($arguments, 'name', 200);
        }
        $status = self::optionalStatus($arguments, $publishing ? self::SHOWN : self::HIDDEN);
        // Only a product nobody but the shop sees changes unasked: one on sale, a private one and a scheduled
        // one (it goes on sale by itself) are publish_product's, which asks the owner first.
        $current = get_post_status($id);
        if (!$publishing && !\in_array($current, [...self::HIDDEN, 'trash', 'auto-draft'], true)) {
            throw new \InvalidArgumentException(\sprintf('Product %d is %s: change_product_content changes only a draft, a product pending review or one in the trash. Change it with publish_product, which asks the owner first.', $id, \is_string($current) ? $current : 'not a draft'));
        }
        if ($publishing) {
            $status = self::shownAs($status, \is_string($current) ? $current : '');
        }
        $this->posts->change($id, $this->change($arguments, $status, $id));
        if ($images !== null) {
            self::setImages($id, $images);
        }

        return $this->productOf($id);
    }

    /**
     * The state publish_product gives a product: the one asked for; without one, a product customers do not see goes on
     * sale, and one they see, a private one and a scheduled one stay as they are (null): the owner said yes to their
     * texts, not to a sale.
     */
    public static function shownAs(?string $status, string $current): ?string
    {
        return $status ?? (\in_array($current, ['publish', 'private', 'future'], true) ? null : 'publish');
    }

    /**
     * The product's name, terms, pictures and warnings, as the tools' arguments give them.
     *
     * @return array{name: string, categories: list<string>, brands: list<string>, tags: list<string>, image_ids: list<int>, safety_warnings: string}
     */
    public function texts(\WP_Post $post): array
    {
        $texts = $this->posts->of([$post->ID])[$post->ID] ?? null;

        return ['name' => $post->post_title, 'categories' => $texts->categories ?? [], 'brands' => $texts->brands ?? [], 'tags' => $texts->tags ?? [], 'image_ids' => self::pictures($post), 'safety_warnings' => $texts->warnings ?? ''];
    }

    /**
     * @return list<int> its picture, then its gallery
     */
    private static function pictures(\WP_Post $post): array
    {
        $image = get_post_thumbnail_id($post->ID);
        $gallery = get_post_meta($post->ID, ProductGallery::META, true);

        return array_values(array_filter([$image === false ? 0 : (int) $image, ...(\is_array($gallery) ? array_map(static fn(mixed $id): int => is_numeric($id) ? (int) $id : 0, $gallery) : [])], static fn(int $id): bool => $id > 0));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function trashProduct(array $arguments): array
    {
        $id = self::productId($arguments);
        if (wp_trash_post($id) === false) {
            throw new \InvalidArgumentException('The product could not be moved to the trash.');
        }

        return $this->productOf($id);
    }

    /** @return array<string, mixed> */
    private function productOf(int $id): array
    {
        $post = get_post($id);
        if (!$post instanceof \WP_Post) {
            throw new \InvalidArgumentException("There is no product {$id}.");
        }

        return $this->product($post);
    }

    /** @return array<string, mixed> */
    private function product(\WP_Post $post): array
    {
        $categories = get_the_terms($post->ID, ProductCategoryTaxonomy::NAME);

        return [
            'id' => $post->ID,
            'name' => $post->post_title,
            'status' => $post->post_status,
            'categories' => \is_array($categories) ? array_values(array_map(static fn(\WP_Term $term): array => ['id' => $term->term_id, 'name' => WordPressProductPosts::name($term)], $categories)) : [],
            'image_ids' => self::pictures($post),
            'permalink' => (string) get_permalink($post),
            'edit_url' => (string) get_edit_post_link($post->ID, 'raw'),
            // A translation is the product's text in another language; its price and stock are the original's.
            'language' => $this->languages->ofPost($post->ID),
            'translation_of' => $this->translations->isTranslation($post->ID) ? $this->translations->original($post->ID) : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function categories(): array
    {
        $terms = get_terms(['taxonomy' => ProductCategoryTaxonomy::NAME, 'hide_empty' => false]);
        if (!\is_array($terms)) {
            return [];
        }
        $categories = [];
        foreach ($terms as $term) {
            if ($term instanceof \WP_Term) {
                $categories[] = self::category($term);
            }
        }

        return $categories;
    }

    /** @return list<array<string, mixed>> */
    private function brands(): array
    {
        $terms = get_terms(['taxonomy' => ProductBrandTaxonomy::NAME, 'hide_empty' => false]);

        return array_values(array_map(static fn(\WP_Term $term): array => ['id' => $term->term_id, 'name' => WordPressProductPosts::name($term), 'parent' => $term->parent, 'products' => $term->count], array_filter(\is_array($terms) ? $terms : [], static fn(mixed $term): bool => $term instanceof \WP_Term)));
    }

    /** @return array<string, mixed> */
    public static function category(\WP_Term $term): array
    {
        return [
            'id' => $term->term_id,
            'name' => WordPressProductPosts::name($term),
            'slug' => $term->slug,
            'parent' => $term->parent,
            'description' => $term->description,
            'products' => $term->count,
            'order' => self::number(get_term_meta($term->term_id, CategoryOrder::META, true)),
            'layout' => \is_string($layout = get_term_meta($term->term_id, CategoryLayout::META, true)) ? $layout : '',
            'thumbnail_id' => self::number(get_term_meta($term->term_id, CategoryThumbnail::META, true)),
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function saveCategory(array $arguments): array
    {
        $name = ToolArguments::requiredString($arguments, 'name', 200);
        // Only what was given: a change leaves the rest as it was.
        $fields = [];
        if (\array_key_exists('description', $arguments)) {
            $fields['description'] = ToolArguments::optionalString($arguments, 'description') ?? '';
        }
        if (\array_key_exists('parent', $arguments)) {
            $fields['parent'] = max(0, ToolArguments::optionalInt($arguments, 'parent') ?? 0);
        }
        $picture = ToolArguments::optionalInt($arguments, 'thumbnail_id') ?? 0;
        if ($picture > 0 && !wp_attachment_is_image($picture)) {
            throw new \InvalidArgumentException("The media library has no picture {$picture}.");
        }
        $id = ToolArguments::optionalInt($arguments, 'id');
        if ($id === null) {
            $saved = wp_insert_term(wp_slash($name), ProductCategoryTaxonomy::NAME, wp_slash($fields));
        } else {
            if (!get_term($id, ProductCategoryTaxonomy::NAME) instanceof \WP_Term) {
                throw new \InvalidArgumentException("There is no category {$id}.");
            }
            $saved = wp_update_term($id, ProductCategoryTaxonomy::NAME, wp_slash(['name' => $name] + $fields));
        }
        if ($saved instanceof \WP_Error) {
            throw new \InvalidArgumentException($saved->get_error_message());
        }
        $termId = (int) $saved['term_id'];
        foreach (['order' => CategoryOrder::META, 'layout' => CategoryLayout::META, 'thumbnail_id' => CategoryThumbnail::META] as $argument => $meta) {
            if (\array_key_exists($argument, $arguments)) {
                update_term_meta($termId, $meta, $arguments[$argument]);
            }
        }
        $term = get_term($termId, ProductCategoryTaxonomy::NAME);
        if (!$term instanceof \WP_Term) {
            throw new \InvalidArgumentException('The category was not saved.');
        }

        return self::category($term);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function deleteCategory(array $arguments): array
    {
        $id = ToolArguments::id($arguments);
        $deleted = wp_delete_term($id, ProductCategoryTaxonomy::NAME);
        if ($deleted !== true) {
            throw new \InvalidArgumentException($deleted instanceof \WP_Error ? $deleted->get_error_message() : "There is no category {$id}, or it is the default one.");
        }

        return ['deleted' => $id];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function uploadImage(array $arguments): array
    {
        // The site's media are WordPress's: a role made on Staff roles may edit the catalog and not have them.
        if (!current_user_can('upload_files')) {
            throw new \InvalidArgumentException('The key\'s role may not add files to the media library. Use a picture that is there, or ask the owner for a key with the Catalog editor role.');
        }
        $name = sanitize_file_name(ToolArguments::requiredString($arguments, 'file_name', 200));
        // Read before the picture is stored: a refusal after it would leave the picture there.
        $alt = ToolArguments::optionalString($arguments, 'alt');
        $temporary = $this->files->write($arguments);
        try {
            // By name and by content, whatever else the media library is let take.
            if (AssistantImages::type($temporary, $name) === null) {
                throw new \InvalidArgumentException('That is not a picture the assistant may add (JPEG, PNG, GIF, WebP, AVIF): check the file and its name\'s extension.');
            }
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $file = ['name' => $name, 'tmp_name' => $temporary];
            $id = media_handle_sideload($file, 0);
            if ($id instanceof \WP_Error) {
                throw new \InvalidArgumentException($id->get_error_message());
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
        if ($alt !== null) {
            update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field($alt));
        }

        return ['id' => $id, 'url' => (string) wp_get_attachment_url($id)];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function change(array $arguments, ?string $status, ?int $id = null): ProductPostChange
    {
        $post = $id === null ? null : get_post($id);
        $text = function (string $key, string $was) use ($arguments): ?string {
            $given = ToolArguments::optionalString($arguments, $key);

            return $given === null ? null : $this->blocks->page($given, $was);
        };

        return new ProductPostChange(
            isset($arguments['name']) ? ToolArguments::requiredString($arguments, 'name', 200) : null,
            $status,
            $text('description', $post->post_content ?? ''),
            $text('short_description', $post->post_excerpt ?? ''),
            ToolArguments::strings($arguments, 'categories'),
            ToolArguments::strings($arguments, 'brands'),
            ToolArguments::strings($arguments, 'tags'),
            warnings: ToolArguments::optionalString($arguments, 'safety_warnings'),
        );
    }

    /**
     * @param list<int> $images
     */
    private static function setImages(int $productId, array $images): void
    {
        $main = array_shift($images);
        if ($main === null) {
            delete_post_thumbnail($productId);
        } else {
            set_post_thumbnail($productId, $main);
        }
        update_post_meta($productId, ProductGallery::META, $images);
    }

    /**
     * The pictures given, each one in the media library; null when none were given.
     *
     * @param array<string, mixed> $arguments
     *
     * @return list<int>|null
     */
    private static function images(array $arguments): ?array
    {
        if (!\array_key_exists('image_ids', $arguments)) {
            return null;
        }
        if (!\is_array($arguments['image_ids'])) {
            throw new \InvalidArgumentException('image_ids is a list of media ids.');
        }
        $ids = [];
        foreach ($arguments['image_ids'] as $id) {
            if (!\is_int($id) || !wp_attachment_is_image($id)) {
                throw new \InvalidArgumentException('image_ids holds ' . (\is_scalar($id) ? (string) $id : 'a value') . ', which is not a picture in the media library: upload_image gives one.');
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /** A number WordPress kept as text or as a number; 0 for anything else. */
    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private static function productId(array $arguments): int
    {
        $id = ToolArguments::id($arguments);
        if (get_post_type($id) !== ProductPostType::NAME) {
            throw new \InvalidArgumentException("There is no product {$id}.");
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $arguments
     * @param list<string>         $allowed   the states the tool may give
     */
    private static function optionalStatus(array $arguments, array $allowed): ?string
    {
        $status = ToolArguments::optionalString($arguments, 'status');
        if ($status !== null && !\in_array($status, $allowed, true)) {
            throw new \InvalidArgumentException('status is one of ' . implode(', ', $allowed) . '.');
        }

        return $status;
    }
}
