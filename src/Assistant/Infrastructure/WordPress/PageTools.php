<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallRefused;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Infrastructure\Descriptions\Words;
use OrillaCart\Settings\Application\LegalSettingsService;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Storefront\Application\ShopPagesService;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\ShopPatterns;
use OrillaCart\Storefront\Infrastructure\WordPress\SavedPage;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * The tools for the shop's own pages (the shop, cart, checkout and account pages, the legal ones, and the landing
 * pages the assistant made from the shop's patterns), never the site's other pages; and what publishing one would do,
 * for the owner: the page and its state, with the whole new text.
 */
final readonly class PageTools implements CallDescription
{
    /** Marks a page the assistant made as a landing page, which these tools may then change. */
    public const string LANDING = '_orillacart_landing';

    public function __construct(
        private ShopPagesService $shopPages,
        private LegalSettingsService $legal,
        private WrittenBlocks $blocks,
    ) {}

    /** @return list<ToolDefinition> */
    public function tools(): array
    {
        $id = ['type' => 'integer', 'minimum' => 1];

        return [
            WordPressToolSource::tool('list_pages', 'List the shop\'s pages', 'The shop\'s own pages, each with what it is for: the shop, cart, checkout and account pages, the legal pages the shop links to (terms, right of withdrawal, the withdrawal form, shipping and payment, legal notice), and the landing pages made with create_landing_page. The site\'s other pages are not the shop\'s; nothing changes.', [], [], true),
            WordPressToolSource::tool('list_patterns', 'List the shop\'s patterns', 'The shop\'s block patterns for landing pages (hero, categories, sale, new arrivals, product spotlight, gift card, a whole launch page), each with its blocks, to make a page from with create_landing_page or to put into a shop page; nothing changes.', [], [], true),
            WordPressToolSource::tool('create_landing_page', 'Create landing page', 'Makes a landing page as a draft, from the shop\'s patterns (by name, in order) and blocks or HTML after them. It is then one of the shop\'s pages: change it with change_page, put it live with publish_page. A product spotlight shows nothing until its Single product block names a product (productId).', [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'patterns' => ['description' => 'Pattern names from list_patterns, such as orillacart/shop-hero.', 'type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 100], 'maxItems' => 20],
                'content' => ['description' => 'Blocks or HTML after the patterns.', 'type' => 'string', 'maxLength' => 200000],
            ], ['title'], false, unasked: 'a draft page nobody but the shop sees; publish_page, which asks, puts it live'),
            WordPressToolSource::tool('show_page', 'Show page', 'One of the shop\'s pages with its whole text, and was, the mark of what was read; nothing changes. The cart, checkout and account pages hold one block each: show_page_layout gives the parts in it.', ['id' => $id], ['id'], true),
            WordPressToolSource::tool('change_page', 'Change page', 'Changes the title or text of one of the shop\'s pages that is a draft or pending review, such as a legal draft the setup made. A published, scheduled or private page changes, or is taken down, with publish_page.', [
                'id' => $id,
                'was' => ['description' => 'With a title or content: the was of show_page, read with the text this is made from. A page changed since is not overwritten.', 'type' => 'string', 'maxLength' => 64],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'content' => ['description' => 'The whole text, HTML or blocks; replaces what it had.', 'type' => 'string', 'maxLength' => 200000],
            ], ['id'], false, unasked: 'a draft page nobody but the shop sees; publish_page, which asks, changes one customers see'),
            WordPressToolSource::tool('publish_page', 'Publish page', 'Puts one of the shop\'s pages live for customers, with a new title or text if given, or takes it back to a draft (publish: false). Changing a published page\'s text is this too. Show the owner the text first: legal pages are what customers agree to.', [
                'id' => $id,
                'publish' => ['description' => 'true puts it live; false takes it back to a draft.', 'type' => 'boolean', 'default' => true],
                'was' => ['description' => 'With a title or content: the was of show_page, read with the text this is made from. A page changed since is not overwritten.', 'type' => 'string', 'maxLength' => 64],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                'content' => ['description' => 'The whole text, HTML or blocks; replaces what it had.', 'type' => 'string', 'maxLength' => 200000],
            ], ['id'], false, Tool::PUBLISHING),
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<array-key, mixed>|null null for a tool that is not one of these
     */
    public function answer(string $tool, array $arguments): ?array
    {
        return match ($tool) {
            'list_pages' => $this->pages(),
            'list_patterns' => self::patterns(),
            'create_landing_page' => $this->createLandingPage($arguments),
            'show_page' => $this->page(ToolArguments::id($arguments), true),
            'change_page' => $this->changePage($arguments, null),
            'publish_page' => $this->changePage($arguments, ($arguments['publish'] ?? true) === false ? 'draft' : 'publish'),
            default => null,
        };
    }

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
        $title = Words::plain(\is_string($arguments['title'] ?? null) ? $arguments['title'] : $post->post_title);
        $lines = [($arguments['publish'] ?? true) === false
            ? "Takes the page \"{$title}\" back to a draft: customers no longer see it."
            : "Puts the page \"{$title}\" live for customers (" . get_permalink($post) . ').'];
        if (\is_string($arguments['title'] ?? null) && $arguments['title'] !== $post->post_title) {
            $lines[] = 'Its title changes from ' . Words::quoted($post->post_title) . '.';
        }
        try {
            self::mustBeAsRead($id, $arguments);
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

    /**
     * A new title or text is made from what was read of the page, and nobody changed it since.
     *
     * @param array<string, mixed> $arguments
     *
     * @throws \InvalidArgumentException
     */
    private static function mustBeAsRead(int $id, array $arguments): void
    {
        $page = get_post($id);
        if ($page instanceof \WP_Post && (isset($arguments['title']) || \array_key_exists('content', $arguments))) {
            SavedPage::mustBe($page, ToolArguments::optionalString($arguments, 'was') ?? '', 'show_page');
        }
    }

    /**
     * The shop's pages and what each is for, as the shop's settings name them.
     *
     * @return array<int, string> by page id
     */
    private function shopPages(): array
    {
        $shop = $this->shopPages->pages();
        $legal = $this->legal->current();
        $roles = [
            'shop' => $shop->shop, 'cart' => $shop->cart, 'checkout' => $shop->checkout, 'account' => $shop->account,
            'terms' => $legal->terms, 'withdrawal' => $legal->withdrawal, 'withdrawal_form' => $legal->withdrawalForm,
            'delivery' => $legal->delivery, 'legal_notice' => $legal->legalNotice,
        ];
        $pages = [];
        foreach ($roles as $role => $id) {
            if ($id !== null) {
                $pages[$id] ??= $role;
            }
        }
        $landing = get_posts(['post_type' => 'page', 'post_status' => ['publish', 'draft', 'pending', 'private'], 'meta_key' => self::LANDING, 'fields' => 'ids', 'numberposts' => 100, 'orderby' => 'ID']); // phpcs:ignore WordPress.DB.SlowDBQuery
        foreach ($landing as $id) {
            if (\is_int($id)) {
                $pages[$id] ??= 'landing';
            }
        }

        return $pages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pages(): array
    {
        $pages = [];
        foreach (array_keys($this->shopPages()) as $id) {
            try {
                $pages[] = $this->page($id, false);
            } catch (\InvalidArgumentException) {
                // A setting that names a page since deleted.
                continue;
            }
        }

        return $pages;
    }

    /**
     * One of the shop's pages; any other is refused, as the assistant runs the shop, not the site.
     *
     * @return array<string, mixed>
     */
    private function page(int $id, bool $content): array
    {
        $role = $this->shopPages()[$id] ?? throw new \InvalidArgumentException("Page {$id} is not one of the shop's pages; list_pages gives them.");
        $post = get_post($id);
        if (!$post instanceof \WP_Post || $post->post_type !== 'page' || $post->post_status === 'trash') {
            throw new \InvalidArgumentException("There is no page {$id}.");
        }
        $page = ['id' => $post->ID, 'for' => $role, 'title' => $post->post_title, 'status' => $post->post_status, 'link' => (string) get_permalink($post)];

        return $content ? $page + ['was' => SavedPage::mark($post), 'content' => $post->post_content] : $page;
    }

    /**
     * The shop's patterns for landing pages (ShopPatterns).
     *
     * @return list<array{name: string, title: string, description: string, content: string}>
     */
    private static function patterns(): array
    {
        $patterns = [];
        foreach (\WP_Block_Patterns_Registry::get_instance()->get_all_registered() as $pattern) {
            ['name' => $name, 'title' => $title, 'content' => $content] = $pattern + ['name' => null, 'title' => null, 'content' => null];
            if (\is_array($pattern['categories'] ?? null) && \in_array(ShopPatterns::CATEGORY, $pattern['categories'], true) && \is_string($name) && \is_string($title) && \is_string($content)) {
                $patterns[] = [
                    'name' => $name,
                    'title' => $title,
                    'description' => \is_string($pattern['description'] ?? null) ? $pattern['description'] : '',
                    'content' => $content,
                ];
            }
        }

        return $patterns;
    }

    /**
     * A draft page made of the shop's patterns and the blocks given, marked as the shop's landing page.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function createLandingPage(array $arguments): array
    {
        if (!current_user_can('edit_pages')) {
            throw new \InvalidArgumentException('The key\'s shop manager may not make pages.');
        }
        $known = array_column(self::patterns(), 'content', 'name');
        $parts = [];
        foreach (ToolArguments::strings($arguments, 'patterns') ?? [] as $name) {
            $parts[] = $known[$name] ?? throw new \InvalidArgumentException("The shop has no pattern {$name}; list_patterns gives them.");
        }
        $content = ToolArguments::optionalString($arguments, 'content');
        if ($content !== null && $content !== '') {
            $parts[] = $this->blocks->page($content, '');
        }
        $id = wp_insert_post(wp_slash([
            'post_type' => 'page',
            'post_status' => 'draft',
            'post_title' => ToolArguments::requiredString($arguments, 'title', 200),
            'post_content' => implode("\n\n", $parts),
            'meta_input' => [self::LANDING => '1'],
        ]), true);
        if ($id instanceof \WP_Error) {
            throw new \InvalidArgumentException($id->get_error_message());
        }

        return $this->page($id, true);
    }

    /**
     * A page's title or text, and with publish_page its state: change_page edits only a draft or a page pending
     * review, and leaves any other (published, scheduled, private) to publish_page, which asks the owner first.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function changePage(array $arguments, ?string $status): array
    {
        $id = ToolArguments::id($arguments);
        $current = $this->page($id, false);
        // Only a page nobody but the shop sees: a published one, a scheduled one (it goes live by itself) and a
        // private one (as a legal page, read by whom it is for) are publish_page's, which asks the owner first.
        if ($status === null && !\in_array($current['status'], ['draft', 'pending'], true)) {
            throw new \InvalidArgumentException(\sprintf('Page %d is %s: change_page edits only a draft or a page pending review. Change it with publish_page, which asks the owner first.', $id, \is_string($current['status']) ? $current['status'] : 'not a draft'));
        }
        if (!current_user_can('edit_page', $id) || ($status === 'publish' && !current_user_can('publish_pages'))) {
            throw new \InvalidArgumentException('The key\'s shop manager may not edit that page.');
        }
        $post = ['ID' => $id];
        self::mustBeAsRead($id, $arguments);
        if (isset($arguments['title'])) {
            $post['post_title'] = ToolArguments::requiredString($arguments, 'title', 200);
        }
        if (\array_key_exists('content', $arguments)) {
            $post['post_content'] = $this->blocks->page(ToolArguments::optionalString($arguments, 'content') ?? '', get_post($id)->post_content ?? '');
        }
        if ($status !== null) {
            $post['post_status'] = $status;
        }
        $updated = wp_update_post(wp_slash($post), true);
        if ($updated instanceof \WP_Error) {
            throw new \InvalidArgumentException($updated->get_error_message());
        }

        return $this->page($id, true);
    }
}
