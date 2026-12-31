<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Admin;

use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Audit\Application\Dto\RecordedChange;
use OrillaCart\Catalog\Application\AmountText;
use OrillaCart\Catalog\Application\BulkEdits;
use OrillaCart\Catalog\Application\Dto\BulkEdit;
use OrillaCart\Catalog\Application\Dto\OfferedVariation;
use OrillaCart\Catalog\Application\Dto\ProductOffer;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Application\ShopCatalog;
use OrillaCart\Catalog\Domain\SafetyExemption;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductTagTaxonomy;
use OrillaCart\Extension\Markup\PageText;
use OrillaCart\Geography\Application\Dto\CountryView;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Inventory\Application\StockroomService;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\Transients;
use Psr\Log\LoggerInterface;

/**
 * WordPress's list of products: a picture, SKU, price and what is in stock beside each name (its filters are
 * ProductListFilters'), and the price in quick edit. The order, the tags and the comments are columns the owner takes
 * out of the screen's options. Bulk edit changes prices, sales and stock (BulkEdits); "Duplicate" copies a product as
 * a draft.
 */
#[AsHook('manage_' . ProductPostType::NAME . '_posts_columns', method: 'columns', filter: true)]
#[AsHook('manage_' . ProductPostType::NAME . '_posts_custom_column', method: 'column', arguments: 2)]
#[AsHook('manage_edit-' . ProductPostType::NAME . '_sortable_columns', method: 'sortable', filter: true)]
#[AsHook('default_hidden_columns', method: 'hidden', filter: true, arguments: 2)]
#[AsHook('quick_edit_custom_box', method: 'quickEdit', arguments: 2)]
#[AsHook('save_post_' . ProductPostType::NAME, method: 'saveQuickEdit', priority: 20)]
#[AsHook('admin_enqueue_scripts', method: 'scripts')]
#[AsHook('bulk_edit_custom_box', method: 'bulkEdit', arguments: 2)]
#[AsHook('bulk_edit_posts', method: 'saveBulkEdit', arguments: 2)]
#[AsHook('admin_notices', method: 'bulkNotice')]
#[AsHook('post_row_actions', method: 'rowActions', filter: true, arguments: 2)]
#[AsHook('admin_post_orillacart_duplicate_product', method: 'duplicate')]
final class ProductList
{
    private const string PRICE_FIELD = 'orillacart_price';
    private const string BULK = 'orillacart_bulk';
    /** What a bulk edit left as it was, for the list the browser comes back to. */
    private const string NOTICE = 'orillacart_bulk_refused_';
    /** WordPress's own bulk edit fields that change products, for the change log. */
    private const array BULK_FIELDS = ['post_status', 'post_author', 'comment_status', 'ping_status', 'post_password', 'tax_input', 'post_category', 'sticky', 'post_parent', 'menu_order'];

    /** @var array<int, ?ProductOffer> by product id, for the page being listed */
    private array $offers = [];

    public function __construct(
        private readonly ShopCatalog $catalog,
        private readonly ProductService $products,
        private readonly TemplateRenderer $templates,
        private readonly BulkEdits $bulk,
        private readonly StockroomService $stockrooms,
        private readonly Translations $translations,
        private readonly ChangeLog $changeLog,
        private readonly LoggerInterface $logger,
        private readonly Makers $makers,
        private readonly GeographyService $geography,
    ) {}

    /**
     * @param array<string, string> $columns
     *
     * @return array<string, string>
     */
    public function columns(array $columns): array
    {
        $listed = [];
        foreach ($columns as $key => $label) {
            if ($key === 'title') {
                $listed['orillacart_image'] = '<span class="dashicons dashicons-format-image" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__('Image', 'orillacart') . '</span>';
            }
            $listed[$key] = $label;
            if ($key === 'title') {
                $listed['orillacart_sku'] = __('SKU', 'orillacart');
                $listed['orillacart_price'] = __('Price', 'orillacart');
                $listed['orillacart_stock'] = __('Stock', 'orillacart');
                $listed['orillacart_order'] = __('Order', 'orillacart');
            }
        }

        return $listed;
    }

    public function column(string $column, int $postId): void
    {
        switch ($column) {
            case 'orillacart_image':
                echo get_the_post_thumbnail($postId, [40, 40]);
                break;
            case 'orillacart_sku':
                echo esc_html($this->offer($postId)->sku ?? '');
                break;
            case 'orillacart_price':
                $offer = $this->offer($postId);
                if ($offer === null) {
                    echo '—';
                    break;
                }
                echo $this->templates->render('storefront/_list_price.html.twig', ['offer' => $offer]);
                // For quick edit, which fills its field from the row: the product's own price, when it sells for it.
                $own = $this->products->ownPrice($postId);
                if ($own !== null) {
                    printf('<span hidden data-orillacart-price="%s"></span>', esc_attr($own));
                }
                break;
            case 'orillacart_stock':
                $offer = $this->offer($postId);
                echo $offer === null ? '—' : self::stock($offer);
                break;
            case 'orillacart_order':
                echo (int) get_post_field('menu_order', $postId);
                break;
        }
    }

    /**
     * @param array<string, string|array<int, string|bool>> $columns
     *
     * @return array<string, string|array<int, string|bool>>
     */
    public function sortable(array $columns): array
    {
        return $columns + ['orillacart_order' => 'menu_order'];
    }

    /**
     * What the list leaves out until the owner ticks it under Screen Options.
     *
     * @param list<string> $hidden
     *
     * @return list<string>
     */
    public function hidden(array $hidden, \WP_Screen $screen): array
    {
        return $screen->id === 'edit-' . ProductPostType::NAME
            ? [...$hidden, 'comments', 'taxonomy-' . ProductTagTaxonomy::NAME, 'orillacart_order']
            : $hidden;
    }

    public function quickEdit(string $column, string $postType): void
    {
        if ($postType !== ProductPostType::NAME || $column !== 'orillacart_price') {
            return;
        }
        printf(
            '<fieldset class="inline-edit-col-right"><div class="inline-edit-col"><label><span class="title">%s</span><span class="input-text-wrap"><input type="text" name="%s" inputmode="decimal" value=""></span></label></div></fieldset>',
            esc_html__('Price', 'orillacart'),
            esc_attr(self::PRICE_FIELD),
        );
    }

    /**
     * Saves the price from quick edit, whose request WordPress checked (nonce and capability) before saving the
     * post. Other saves carry no such field. A price that is not one is refused where quick edit shows its errors:
     * WordPress puts what the request ends with under the fields when it is not the row.
     */
    public function saveQuickEdit(int $postId): void
    {
        $price = $_POST[self::PRICE_FIELD] ?? null;
        if (!wp_doing_ajax() || ($_POST['action'] ?? null) !== 'inline-save' || !\is_string($price) || !current_user_can('edit_post', $postId)) {
            return;
        }
        if (trim($price) === '') {
            return;
        }
        if (AmountText::ambiguous($price)) {
            wp_die(esc_html__('The price was not saved: a comma before three digits could be a thousands separator or a decimal comma. Write the price without the separator, such as 1299, or with a decimal point, such as 1.299.', 'orillacart'));
        }
        $price = AmountText::read($price);
        if ($price === null || preg_match(SaveProduct::AMOUNT, $price) !== 1) {
            wp_die(esc_html__('The price was not saved: use a number such as 19.90.', 'orillacart'));
        }
        try {
            // The change log has it with the rest of quick edit's fields (RecordProductPostSaves).
            $this->products->changePrice($postId, $price);
        } catch (RuleViolation $e) {
            wp_die(esc_html(\sprintf(
                /* translators: %s: why the price was refused */
                __('The price was not saved: %s', 'orillacart'),
                $this->translations->text($e->text),
            )));
        }
    }

    /** Bulk edit's own fields: the price, the sale and the stock in a stockroom, each left as it is by default. */
    public function bulkEdit(string $column, string $postType): void
    {
        if ($postType !== ProductPostType::NAME || $column !== 'orillacart_price') {
            return;
        }
        $select = self::select(...);
        $input = static fn(string $name, string $mode = 'decimal'): string => \sprintf('<input type="text" name="%s[%s]" inputmode="%s" size="8" value="">', self::BULK, esc_attr($name), esc_attr($mode));
        $rooms = ['' => __('— Stockroom —', 'orillacart')];
        foreach ($this->stockrooms->stockrooms() as $room) {
            $rooms[$room->id] = $room->name;
        }
        printf(
            '<fieldset class="inline-edit-col-right"><div class="inline-edit-col"><label class="alignleft"><span class="title">%s</span>%s %s</label><label class="alignleft"><span class="title">%s</span>%s %s</label><label class="alignleft"><span class="title">%s</span>%s %s %s</label><label class="alignleft"><span class="title">%s</span>%s</label><label class="alignleft"><span class="title">%s</span>%s</label><br class="clear"><label class="alignleft"><span class="title">%s</span>%s</label><br class="clear"><label class="alignleft"><span class="title">%s</span>%s</label><br class="clear"><p class="howto">%s</p></div></fieldset>',
            esc_html__('Price', 'orillacart'),
            $select('price', ['' => __('— No change —', 'orillacart'), 'set' => __('Set to', 'orillacart'), 'raise' => __('Raise by', 'orillacart'), 'lower' => __('Lower by', 'orillacart'), 'raise_percent' => __('Raise by %', 'orillacart'), 'lower_percent' => __('Lower by %', 'orillacart')]),
            $input('price_by'),
            esc_html__('Sale', 'orillacart'),
            $select('sale', ['' => __('— No change —', 'orillacart'), 'set' => __('Set to', 'orillacart'), 'percent_off' => __('% off the price', 'orillacart'), 'remove' => __('End the sale', 'orillacart')]),
            $input('sale_by'),
            esc_html__('Stock', 'orillacart'),
            $select('stockroom', $rooms),
            $select('stock', ['' => __('— No change —', 'orillacart'), 'set' => __('Set to', 'orillacart'), 'add' => __('Add', 'orillacart')]),
            $input('stock_by', 'numeric'),
            esc_html__('Maker', 'orillacart'),
            $select('maker', ['' => __('— No change —', 'orillacart'), '0' => __('As the brand or category says', 'orillacart')] + $this->makers->names()),
            esc_html__('EU product safety', 'orillacart'),
            $select('safety', ['' => __('— No change —', 'orillacart'), 'covered' => __('Covered', 'orillacart')] + $this->exemptions()),
            esc_html__('Customs code', 'orillacart'),
            $input('customs_code', 'numeric'),
            esc_html__('Made in', 'orillacart'),
            $select('origin', ['' => __('— No change —', 'orillacart'), 'none' => __('— None —', 'orillacart')] + $this->countries()),
            esc_html__('Products with variations change each variation, from its own price and stock.', 'orillacart'),
        );
    }

    /**
     * Applies bulk edit's own fields to the products WordPress just saved, whose request it checked (nonce and
     * capability). What could not be changed is told on the list the browser comes back to.
     *
     * @param list<int>            $updated
     * @param array<string, mixed> $shared
     */
    public function saveBulkEdit(array $updated, array $shared): void
    {
        $fields = $_REQUEST[self::BULK] ?? null;
        if (!\is_array($fields) || ($shared['post_type'] ?? ProductPostType::NAME) !== ProductPostType::NAME || !current_user_can(Capability::CATALOG)) {
            return;
        }
        $fields = wp_unslash($fields);
        $text = static fn(string $name): string => \is_array($fields) && \is_string($fields[$name] ?? null) ? trim($fields[$name]) : '';
        // An amount written in a way it is not read in (AmountText) goes on as it is, for the edit to refuse.
        $amount = static fn(string $name): string => AmountText::read($text($name)) ?? $text($name);
        $edit = new BulkEdit(
            $text('price') === '' ? null : $text('price'),
            $amount('price_by'),
            $text('sale') === '' ? null : $text('sale'),
            $amount('sale_by'),
            $text('stock') === '' ? null : $text('stock'),
            ctype_digit($text('stockroom')) ? (int) $text('stockroom') : null,
            preg_match('/^-?\d{1,9}$/D', $text('stock_by')) === 1 ? (int) $text('stock_by') : 0,
            ctype_digit($text('maker')) ? (int) $text('maker') : null,
            $text('safety') === '' ? null : ($text('safety') === 'covered' ? '' : $text('safety')),
            $text('customs_code') === '' ? null : $text('customs_code'),
            $text('origin') === '' ? null : ($text('origin') === 'none' ? '' : $text('origin')),
        );
        $products = array_values(array_filter(array_map(intval(...), $updated), static fn(int $id): bool => get_post_type($id) === ProductPostType::NAME));
        // WordPress's own fields, which it changed already: what it left as it was it took out.
        $wordpress = array_intersect_key($shared, array_flip(self::BULK_FIELDS));
        if ($edit->price === null && $edit->sale === null && $edit->stock === null && $edit->makerId === null && $edit->safetyExemption === null && $edit->customsCode === null && $edit->originCountry === null) {
            if ($wordpress !== [] && $products !== []) {
                $this->logChange('PUT', '/products/bulk-edit', '/products/bulk-edit', ['products' => $products] + $wordpress);
            }

            return;
        }
        try {
            $refused = array_map($this->translations->text(...), $this->bulk->apply($products, $edit, get_current_user_id()));
            $this->logChange('PUT', '/products/bulk-edit', '/products/bulk-edit', $wordpress + array_filter([
                'products' => $products,
                'price' => $edit->price === null ? null : [$edit->price, $edit->priceBy],
                'sale' => $edit->sale === null ? null : [$edit->sale, $edit->saleBy],
                'stock' => $edit->stock === null ? null : [$edit->stock, $edit->stockroomId, $edit->stockBy],
                'maker' => $edit->makerId,
                'safety_exemption' => $edit->safetyExemption,
                'customs_code' => $edit->customsCode,
                'origin_country' => $edit->originCountry,
                'refused' => $refused === [] ? null : $refused,
            ], static fn(mixed $value): bool => $value !== null));
        } catch (RuleViolation $e) {
            $refused = [$this->translations->text($e->text)];
        }
        if ($refused !== []) {
            Transients::keep(self::NOTICE . get_current_user_id(), $refused, MINUTE_IN_SECONDS * 5);
        }
    }

    /** @return array<string, string> why the EU's product safety rules may not cover a product, by its key */
    private function exemptions(): array
    {
        $reasons = [];
        foreach (SafetyExemption::cases() as $reason) {
            /* translators: %s: why, such as "Food" */
            $reasons[$reason->value] = \sprintf(__('Not covered: %s', 'orillacart'), $this->translations->text($reason->label()));
        }

        return $reasons;
    }

    /** @return array<string, string> the countries' names by their codes */
    private function countries(): array
    {
        return array_column(array_map(static fn(CountryView $one): array => [$one->code, $one->name], $this->geography->countries()), 1, 0);
    }

    public function bulkNotice(): void
    {
        if (get_current_screen()?->id !== 'edit-' . ProductPostType::NAME) {
            return;
        }
        $key = self::NOTICE . get_current_user_id();
        $refused = get_transient($key);
        if (!\is_array($refused) || $refused === []) {
            return;
        }
        delete_transient($key);
        printf(
            '<div class="notice notice-warning is-dismissible"><p>%s</p><ul>%s</ul></div>',
            esc_html__('Bulk edit left some products as they were:', 'orillacart'),
            implode('', array_map(static fn(mixed $line): string => '<li>' . esc_html(\is_string($line) ? $line : '') . '</li>', $refused)),
        );
    }

    /**
     * "Duplicate" under each product's name.
     *
     * @param array<string, string> $actions
     *
     * @return array<string, string>
     */
    public function rowActions(array $actions, \WP_Post $post): array
    {
        if ($post->post_type !== ProductPostType::NAME || !current_user_can(Capability::CATALOG)) {
            return $actions;
        }
        $url = wp_nonce_url(add_query_arg(['action' => 'orillacart_duplicate_product', 'product' => $post->ID], admin_url('admin-post.php')), 'orillacart_duplicate_' . $post->ID);
        $actions['orillacart_duplicate'] = \sprintf('<a href="%s">%s</a>', esc_url($url), esc_html__('Duplicate', 'orillacart'));

        return $actions;
    }

    /** Copies the product as a draft and opens the copy. */
    public function duplicate(): void
    {
        $id = isset($_GET['product']) && \is_string($_GET['product']) ? absint($_GET['product']) : 0;
        if ($id === 0 || !current_user_can(Capability::CATALOG) || !current_user_can('edit_post', $id)) {
            wp_die(esc_html__('You may not copy this product.', 'orillacart'), '', ['response' => 403]);
        }
        check_admin_referer('orillacart_duplicate_' . $id);
        try {
            $copy = $this->products->duplicate($id);
            $this->logChange('POST', '/products/{id}/duplicate', "/products/{$id}/duplicate", ['copy' => $copy->id]);
        } catch (RuleViolation $e) {
            wp_die(esc_html($this->translations->text($e->text)), esc_html__('Duplicate', 'orillacart'), ['response' => 422, 'back_link' => true]);
        }
        wp_safe_redirect(get_edit_post_link($copy->id, 'raw') ?? admin_url('edit.php?post_type=' . ProductPostType::NAME));
        exit;
    }

    /**
     * Writes the change into the change log, as the shop's API does for its routes; a record that cannot be
     * written is logged instead, never in the change's way.
     *
     * @param array<string, mixed> $values
     */
    private function logChange(string $method, string $route, string $path, array $values): void
    {
        try {
            $this->changeLog->record(RecordedChange::by(get_current_user_id(), $method, $route, $path, $values));
        } catch (\Throwable $e) {
            $this->logger->error('The change log could not record {route}: {message}', ['route' => "{$method} {$route}", 'message' => $e->getMessage()]);
        }
    }

    /** How many can be sold now, over its variations where it has them; loud only where some or all are gone. */
    private static function stock(ProductOffer $offer): string
    {
        $available = $offer->variations === []
            ? [$offer->available]
            : array_map(static fn(OfferedVariation $variation): ?int => $variation->available, $offer->variations);
        $gone = \count(array_filter($available, static fn(?int $left): bool => $left !== null && $left <= 0));
        if ($gone > 0) {
            return \sprintf('<strong class="orillacart-list-gone">%s</strong>', $gone === \count($available) ? esc_html__('Out of stock', 'orillacart') : esc_html__('Partly out of stock', 'orillacart'));
        }

        return \in_array(null, $available, true) ? esc_html__('Always available', 'orillacart') : esc_html(number_format_i18n(array_sum($available)));
    }

    /** @param array<int|string, string> $choices */
    private static function select(string $name, array $choices): string
    {
        $options = '';
        foreach ($choices as $value => $label) {
            $options .= \sprintf('<option value="%s">%s</option>', esc_attr((string) $value), esc_html($label));
        }

        return \sprintf('<select name="%s[%s]">%s</select>', self::BULK, esc_attr($name), $options);
    }

    public function scripts(string $hook): void
    {
        if ($hook !== 'edit.php' || get_current_screen()?->post_type !== ProductPostType::NAME) {
            return;
        }
        // Quick edit copies the row's price into its field when it opens.
        wp_add_inline_script('inline-edit-post', <<<'JS'
            ( function () {
                const edit = window.inlineEditPost && window.inlineEditPost.edit;
                if ( ! edit ) { return; }
                window.inlineEditPost.edit = function ( id ) {
                    edit.apply( this, arguments );
                    const postId = typeof id === 'object' ? this.getId( id ) : id;
                    const price = document.querySelector( '#post-' + postId + ' [data-orillacart-price]' );
                    const field = document.querySelector( '#edit-' + postId + ' input[name="orillacart_price"]' );
                    // Without one (variations, a bundle priced by its items) the field stays empty and off.
                    if ( field ) {
                        field.value = price ? price.dataset.orillacartPrice : '';
                        field.disabled = ! price;
                    }
                };
            } )();
            JS);
        // Beside "Add New": the products file out and back in.
        wp_add_inline_script('inline-edit-post', \sprintf(
            '( function () { const add = document.querySelector( ".wrap .page-title-action" ); if ( ! add ) { return; } const link = document.createElement( "a" ); link.className = "page-title-action"; link.href = %s; link.textContent = %s; add.after( link ); } )();',
            PageText::json(admin_url('admin.php?page=orillacart-exchange')),
            PageText::json(__('Import and export', 'orillacart')),
        ));
        wp_add_inline_style('list-tables', '.column-orillacart_image{width:52px}.column-orillacart_order{width:5em}.column-orillacart_sku{width:10em}');
    }

    private function offer(int $id): ?ProductOffer
    {
        if (!\array_key_exists($id, $this->offers)) {
            global $wp_query;
            // One query for the whole page of rows.
            $ids = [];
            foreach ($wp_query instanceof \WP_Query ? $wp_query->posts ?? [] : [] as $post) {
                if ($post instanceof \WP_Post) {
                    $ids[] = $post->ID;
                }
            }
            $offers = $this->catalog->offers(array_values(array_unique([$id, ...$ids])));
            foreach (array_unique([$id, ...$ids]) as $listed) {
                $this->offers[$listed] = $offers[$listed] ?? null;
            }
        }

        return $this->offers[$id];
    }
}
