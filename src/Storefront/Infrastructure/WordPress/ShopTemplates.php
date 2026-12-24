<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ProductTemplate;

/**
 * The shop's own page templates, by names of the shop's (design 85), and none of the theme's others. They are WordPress's: a changed
 * one is a post in the database, kept as the site editor keeps it, and takes the place of the
 * plugin's or the theme's file, which no one writes. Going back is deleting that post.
 *
 * A trial is a template of its own that one product no customer sees is set to use.
 */
final readonly class ShopTemplates
{
    private const array SLUGS = [
        'product' => 'single-' . ProductPostType::NAME,
        'product_wide' => ProductTemplate::WIDE,
        'product_text' => ProductTemplate::TEXT,
        'category' => 'taxonomy-' . ProductCategoryTaxonomy::NAME,
        'brand' => 'taxonomy-' . ProductBrandTaxonomy::NAME,
        'tag' => 'taxonomy-' . ProductTagTaxonomy::NAME,
    ];
    /** @var list<string> */
    public const array NAMES = ['product', 'product_wide', 'product_text', 'category', 'brand', 'tag'];
    private const string TRIAL = 'orillacart-trial-';
    /** Where WordPress keeps which template a post chose. */
    private const string CHOSEN = '_wp_page_template';
    /** What the product had chosen before its trial. */
    private const string BEFORE = '_orillacart_template_before_trial';

    public function __construct(private WrittenBlocks $blocks) {}

    /** @return array{templates: list<array<string, mixed>>, trials: list<array<string, mixed>>, blocks: list<string>} */
    public function all(): array
    {
        self::needBlockTheme();
        $trials = [];
        foreach (get_block_templates() as $template) {
            if (preg_match('/\A' . self::TRIAL . '(\d+)\z/', $template->slug, $found) === 1) {
                $trials[] = self::trialOf((int) $found[1]);
            }
        }

        return [
            'templates' => array_values(array_map(self::about(...), self::NAMES)),
            'trials' => $trials,
            'blocks' => WrittenBlocks::names(),
        ];
    }

    /** @return array<string, mixed> */
    public function show(string $name): array
    {
        return self::about($name) + ['content' => self::template($name)->content];
    }

    /**
     * @param string $was the mark show() gave with the content this one was made from
     *
     * @return array<string, mixed>
     */
    public function change(string $name, string $was, string $content): array
    {
        $template = self::unchanged($name, $was);
        self::save($template, $template->slug, $template->title, $this->blocks->template($content, $template->content));

        return $this->show($name);
    }

    /** @return array<string, mixed> the template as it is again, and what was taken away */
    public function reset(string $name, string $was): array
    {
        $template = self::unchanged($name, $was);
        if ($template->source !== 'custom') {
            throw new \InvalidArgumentException("The template {$name} is the original already.");
        }
        self::remove($template);

        return $this->show($name) + ['removed_content' => $template->content];
    }

    /** @return array<string, mixed> */
    public function try(int $productId, string $content): array
    {
        self::needBlockTheme();
        $product = self::product($productId);
        if (!\in_array($product->post_status, ['draft', 'pending'], true)) {
            throw new \InvalidArgumentException("Customers may see the product {$productId}: a trial is for a draft. Make one with create_product, or name another.");
        }
        $chosen = get_post_meta($productId, self::CHOSEN, true);
        $trial = self::trial($productId);
        $blocks = $this->blocks->template($content, $trial->content ?? self::template('product')->content);
        self::save($trial, self::TRIAL . $productId, "Trial on product {$productId}", $blocks);
        if ($trial === null) {
            update_post_meta($productId, self::BEFORE, \is_string($chosen) ? $chosen : '');
        }
        update_post_meta($productId, self::CHOSEN, self::TRIAL . $productId);

        return self::trialOf($productId) + ['content' => $this->tried($productId)];
    }

    /** The content of a product's trial. */
    public function tried(int $productId): string
    {
        return self::trial($productId)->content ?? throw new \InvalidArgumentException("No template is on trial on the product {$productId}; list_templates gives the trials.");
    }

    /** @return array<string, mixed> The product, deleted since or not, has the template it had before; the trial is gone. */
    public function endTrial(int $productId): array
    {
        $trial = self::trial($productId) ?? throw new \InvalidArgumentException("No template is on trial on the product {$productId}; list_templates gives the trials.");
        if (get_post_type($productId) === ProductPostType::NAME) {
            self::product($productId);
        }
        self::remove($trial);
        if (get_post_meta($productId, self::CHOSEN, true) === self::TRIAL . $productId) {
            $before = get_post_meta($productId, self::BEFORE, true);
            if (\is_string($before) && $before !== '') {
                update_post_meta($productId, self::CHOSEN, $before);
            } else {
                delete_post_meta($productId, self::CHOSEN);
            }
        }
        delete_post_meta($productId, self::BEFORE);

        return ['product_id' => $productId, 'ended' => true, 'removed_content' => $trial->content];
    }

    /** The template's blocks with this content, as change() would save them. */
    public function written(string $name, string $content): string
    {
        return $this->blocks->template($content, self::template($name)->content);
    }

    /** What the owner calls it, such as "Product". */
    public function title(string $name): string
    {
        return self::template($name)->title;
    }

    /** @return array<string, mixed> */
    private static function about(string $name): array
    {
        $template = self::template($name);

        return ['name' => $name, 'title' => $template->title, 'description' => $template->description, 'changed' => $template->source === 'custom', 'was' => self::mark($template)];
    }

    /** @return array<string, mixed> */
    private static function trialOf(int $productId): array
    {
        $post = get_post($productId);
        if (!$post instanceof \WP_Post || $post->post_type !== ProductPostType::NAME) {
            return ['product_id' => $productId, 'product' => null, 'customers_see_it' => false, 'preview' => null];
        }

        return ['product_id' => $productId, 'product' => $post->post_title, 'customers_see_it' => $post->post_status === 'publish', 'preview' => $post->post_status === 'publish' ? (string) get_permalink($post) : get_preview_post_link($post)];
    }

    private static function trial(int $productId): ?\WP_Block_Template
    {
        return get_block_template(get_stylesheet() . '//' . self::TRIAL . $productId);
    }

    private static function product(int $id): \WP_Post
    {
        $post = get_post($id);
        if (!$post instanceof \WP_Post || $post->post_type !== ProductPostType::NAME) {
            throw new \InvalidArgumentException("There is no product {$id}.");
        }
        if (!current_user_can('edit_post', $id)) {
            throw new \InvalidArgumentException('The key\'s shop manager may not edit that product.');
        }

        return $post;
    }

    private static function template(string $name): \WP_Block_Template
    {
        self::needBlockTheme();
        $slug = self::SLUGS[$name] ?? throw new \InvalidArgumentException("The shop has no template {$name}: they are " . implode(', ', self::NAMES) . '.');

        return get_block_template(get_stylesheet() . '//' . $slug) ?? throw new \InvalidArgumentException("The theme leaves the template {$name} out.");
    }

    private static function unchanged(string $name, string $was): \WP_Block_Template
    {
        $template = self::template($name);
        if (!hash_equals(self::mark($template), $was)) {
            throw new \InvalidArgumentException("The template {$name} has changed since it was read, perhaps in the site editor: read it again with show_template, and make the change on that.");
        }

        return $template;
    }

    private static function mark(\WP_Block_Template $template): string
    {
        return substr(hash('sha256', $template->source . "\n" . $template->content), 0, 16);
    }

    private static function needBlockTheme(): void
    {
        if (!wp_is_block_theme()) {
            throw new \InvalidArgumentException('The site\'s theme is not a block theme, so its pages have no templates of blocks.');
        }
    }

    /**
     * Kept as WordPress's site editor keeps it: a published post of its template type, of the theme in use.
     */
    private static function save(?\WP_Block_Template $template, string $slug, string $title, string $content): void
    {
        self::needRight();
        if ($template !== null && $template->source === 'custom' && $template->wp_id !== null) {
            $id = wp_update_post(wp_slash(['ID' => $template->wp_id, 'post_content' => $content]), true);
        } else {
            $id = wp_insert_post(wp_slash([
                'post_type' => $template->type ?? 'wp_template',
                'post_status' => 'publish',
                'post_name' => $slug,
                'post_title' => $title,
                'post_excerpt' => $template->description ?? '',
                'post_content' => $content,
                'meta_input' => $template === null ? [] : ['origin' => $template->source],
            ]), true);
            if (\is_int($id)) {
                $theme = wp_set_object_terms($id, get_stylesheet(), 'wp_theme');
                if ($theme instanceof \WP_Error) {
                    wp_delete_post($id, true);
                    $id = $theme;
                }
            }
        }
        if ($id instanceof \WP_Error) {
            throw new \InvalidArgumentException($id->get_error_message());
        }
    }

    private static function remove(\WP_Block_Template $template): void
    {
        self::needRight();
        if ($template->source !== 'custom' || $template->wp_id === null || !wp_delete_post($template->wp_id, true) instanceof \WP_Post) {
            throw new \InvalidArgumentException('WordPress did not remove the template.');
        }
    }

    /**
     * WordPress lets only who may edit the theme (edit_theme_options) change a template. A key's role never holds that, as
     * it holds nothing of the site's; so the right asked for is that of the person the key acts for.
     */
    private static function needRight(): void
    {
        $user = wp_get_current_user();
        if (($user->allcaps['edit_theme_options'] ?? false) !== true && !is_super_admin($user->ID)) {
            throw new \InvalidArgumentException('The site\'s templates are an administrator\'s to change, and whoever connected the assistant is none: an administrator can connect it, or make the change in the site editor.');
        }
    }
}
