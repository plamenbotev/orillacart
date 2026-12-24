<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\WordPress\DefaultLayouts;
use OrillaCart\Storefront\Application\ShopPagesService;

/**
 * The parts of the cart, the checkout and the account as the assistant arranges them (design 92). What is read and
 * changed is what stands inside the page's own block, never that block or what is around it: it keeps the page
 * private and out of caches, and no arrangement can lose it. An arrangement is what an owner makes in the editor, and
 * the editor opens it.
 *
 * @phpstan-import-type Block from ParsedBlocks
 */
final readonly class ArrangedPages
{
    /** The block each page is. */
    private const array BLOCKS = ['cart' => 'orillacart/cart', 'checkout' => 'orillacart/checkout', 'account' => 'orillacart/account'];
    /** @var list<string> */
    public const array NAMES = ['cart', 'checkout', 'account'];
    /** Blocks of other places that a page's own layout has. */
    private const array ALSO = ['account' => ['orillacart/wishlist']];
    /** What stood in the page before its last change here, to go back to. */
    private const string BEFORE = '_orillacart_layout_before';

    public function __construct(
        private ShopPagesService $pages,
        private WrittenBlocks $blocks,
        private DefaultLayouts $layouts,
        private ContentLanguages $languages,
    ) {}

    /** @return array<string, mixed> */
    public function show(string $page, ?string $language): array
    {
        $post = $this->page($page, $language);
        $inside = self::inside($page, $post);

        return [
            'page' => $page,
            'page_id' => $post->ID,
            'title' => $post->post_title,
            'status' => $post->post_status,
            'link' => (string) get_permalink($post),
            'changed' => $inside !== [],
            'can_go_back' => metadata_exists('post', $post->ID, self::BEFORE),
            'trial' => self::trialOf($post->ID),
            'needed' => $this->needed($page),
            'parts' => $this->parts($page),
            'was' => SavedPage::mark($post),
            'content' => ParsedBlocks::written($this->opened($page, $inside)),
        ];
    }

    /**
     * Shows an arrangement on a copy of the page nobody but the shop sees; the page itself stays as it is.
     *
     * @return array<string, mixed>
     */
    public function try(string $page, ?string $language, string $content): array
    {
        $post = $this->page($page, $language);
        if (!current_user_can('edit_pages')) {
            throw new \InvalidArgumentException('The key\'s shop manager may not make pages.');
        }
        $arranged = self::withInside($page, $post, ParsedBlocks::of($this->written($page, $language, $content)));
        $trial = PageTrial::of($post->ID);
        $id = $trial->ID ?? wp_insert_post(wp_slash([
            'post_type' => 'page',
            'post_status' => 'draft',
            /* translators: %s: a page's title, "Checkout" */
            'post_title' => \sprintf(__('%s (trial)', 'orillacart'), $post->post_title),
            'page_template' => (string) get_page_template_slug($post),
            'meta_input' => [PageTrial::OF => (string) $post->ID],
        ]), true);
        if ($id instanceof \WP_Error) {
            throw new \InvalidArgumentException($id->get_error_message());
        }
        try {
            SavedPage::save($id, $arranged);
        } catch (\InvalidArgumentException $e) {
            if ($trial === null) {
                wp_delete_post($id, true);
            }
            throw $e;
        }
        $code = $this->languages->ofPost($post->ID);
        $spoken = array_find($this->languages->languages(), static fn($one): bool => $one->code === $code);
        if ($trial === null && $spoken !== null) {
            $this->languages->setPostLanguage($id, $spoken);
        }

        return $this->show($page, $language);
    }

    /** The arrangement on trial, as the owner may have changed it in the editor since. */
    public function tried(string $page, ?string $language): string
    {
        $trial = $this->trial($page, $language);

        return ParsedBlocks::written($this->opened($page, self::inside($page, $trial)));
    }

    /** @return array<string, mixed> the page again, and the blocks of the copy, which is gone */
    public function endTrial(string $page, ?string $language): array
    {
        $trial = $this->trial($page, $language);
        $content = $this->tried($page, $language);
        if (!current_user_can('delete_post', $trial->ID) || !wp_delete_post($trial->ID, true) instanceof \WP_Post) {
            throw new \InvalidArgumentException('WordPress did not remove the trial.');
        }

        return $this->show($page, $language) + ['removed_content' => $content];
    }

    /**
     * @param string $was the mark show() gave with what this was made from
     *
     * @return array<string, mixed>
     */
    public function change(string $page, ?string $language, string $was, string $content): array
    {
        $post = $this->page($page, $language);
        SavedPage::mustBe($post, $was, 'show_page_layout');

        return $this->put($page, $language, $post, ParsedBlocks::of($this->written($page, $language, $content)));
    }

    /**
     * The original parts again, or what stood there before the last change here.
     *
     * @return array<string, mixed>
     */
    public function reset(string $page, ?string $language, string $was, bool $toPrevious): array
    {
        $post = $this->page($page, $language);
        SavedPage::mustBe($post, $was, 'show_page_layout');

        return $this->put($page, $language, $post, $toPrevious ? $this->previous($post) : []);
    }

    /** What the page would show after reset(), for the owner who is asked. */
    public function afterReset(string $page, ?string $language, bool $toPrevious): string
    {
        return ParsedBlocks::written($this->opened($page, $toPrevious ? $this->previous($this->page($page, $language)) : []));
    }

    /**
     * What would be saved for this: checked as anything the assistant writes, with every part an order needs.
     *
     * @throws \InvalidArgumentException for what the page may not have
     */
    public function written(string $page, ?string $language, string $content): string
    {
        $post = $this->page($page, $language);
        $trial = PageTrial::of($post->ID);
        $now = [...$this->opened($page, self::inside($page, $post)), ...($trial === null ? [] : self::insideOrNone($page, $trial))];
        $written = ParsedBlocks::of($this->blocks->inside(self::BLOCKS[$page], $this->parts($page), $content, ParsedBlocks::written($now)));
        $own = $this->parts($page);
        $names = array_count_values(array_filter(array_column(ParsedBlocks::all($written), 'blockName'), static fn(?string $name): bool => \in_array($name, $own, true) && !\in_array($name, self::ALSO[$page] ?? [], true)));
        $twice = array_find_key($names, static fn(int $times): bool => $times > 1);
        if ($twice !== null) {
            throw new \InvalidArgumentException("The block {$twice} stands here twice: a page has each of its parts once.");
        }

        return ParsedBlocks::written(ParsedBlocks::each($written, $this->withNeeded(...)));
    }

    /** What customers call the page, with the language asked for: its versions may share a title. */
    public function title(string $page, ?string $language): string
    {
        return $this->page($page, $language)->post_title . ($language === null ? '' : " ({$language})");
    }

    /** Where to look at the arrangement on trial. */
    public function preview(string $page, ?string $language): string
    {
        return (string) get_preview_post_link($this->trial($page, $language));
    }

    /** @throws \InvalidArgumentException when the page is not as show() gave it with this mark */
    public function mustBe(string $page, ?string $language, string $was): void
    {
        SavedPage::mustBe($this->page($page, $language), $was, 'show_page_layout');
    }

    /** @return list<string> the blocks one of these pages has and nothing else may */
    public function allParts(): array
    {
        return array_values(array_unique(array_merge(...array_map($this->parts(...), self::NAMES))));
    }

    /**
     * @param list<Block> $inside
     *
     * @return array<string, mixed>
     */
    private function put(string $page, ?string $language, \WP_Post $post, array $inside): array
    {
        $before = ParsedBlocks::written(self::inside($page, $post));
        SavedPage::save($post->ID, self::withInside($page, $post, $inside));
        update_post_meta($post->ID, self::BEFORE, wp_slash($before));

        return $this->show($page, $language);
    }

    /** @return list<Block> */
    private function previous(\WP_Post $post): array
    {
        $before = metadata_exists('post', $post->ID, self::BEFORE) ? get_post_meta($post->ID, self::BEFORE, true) : null;

        return \is_string($before) ? ParsedBlocks::named(ParsedBlocks::of($before)) : throw new \InvalidArgumentException('This page was not rearranged here yet, so there is nothing to go back to; "original" gives the shop\'s own parts.');
    }

    /** The page the shop has for this, or its version in a language of the site's. */
    private function page(string $page, ?string $language): \WP_Post
    {
        $pages = $this->pages->pages();
        $id = match ($page) {
            'cart' => $pages->cart,
            'checkout' => $pages->checkout,
            'account' => $pages->account,
            default => throw new \InvalidArgumentException('page is one of ' . implode(', ', self::NAMES) . '.'),
        } ?? throw new \InvalidArgumentException("The shop has no page chosen for its {$page}.");
        if ($language !== null) {
            $id = $this->languages->postTranslations($id)[$language] ?? throw new \InvalidArgumentException("The {$page} page has no version in the language {$language}.");
        }
        $post = get_post($id);
        if (!$post instanceof \WP_Post || $post->post_type !== 'page' || $post->post_status === 'trash') {
            throw new \InvalidArgumentException("The shop's {$page} page is gone.");
        }
        if (!current_user_can('edit_page', $post->ID)) {
            throw new \InvalidArgumentException('The key\'s shop manager may not edit that page.');
        }

        return $post;
    }

    private function trial(string $page, ?string $language): \WP_Post
    {
        return PageTrial::of($this->page($page, $language)->ID) ?? throw new \InvalidArgumentException("No arrangement of the {$page} is on trial; try_page_layout makes one.");
    }

    /** @return array{page_id: int, preview: string, edit: string}|null */
    private static function trialOf(int $pageId): ?array
    {
        $trial = PageTrial::of($pageId);

        return $trial === null ? null : ['page_id' => $trial->ID, 'preview' => (string) get_preview_post_link($trial), 'edit' => (string) get_edit_post_link($trial->ID, 'raw')];
    }

    /**
     * What stands inside the page's block, none when nobody arranged it.
     *
     * @return list<Block>
     */
    private static function inside(string $page, \WP_Post $post): array
    {
        $block = array_find(ParsedBlocks::all(ParsedBlocks::of($post->post_content)), static fn(array $block): bool => $block['blockName'] === self::BLOCKS[$page])
            ?? throw new \InvalidArgumentException("The page \"{$post->post_title}\" does not hold the block " . self::BLOCKS[$page] . ' itself, perhaps in a pattern: arrange it in the editor.');

        return ParsedBlocks::named(ParsedBlocks::inside($block));
    }

    /** @return list<Block> */
    private static function insideOrNone(string $page, \WP_Post $post): array
    {
        try {
            return self::inside($page, $post);
        } catch (\InvalidArgumentException) {
            return [];
        }
    }

    /**
     * The page's text with these inside its block and the rest as it is.
     *
     * @param list<Block> $inside
     */
    private static function withInside(string $page, \WP_Post $post, array $inside): string
    {
        $done = false;

        return serialize_blocks(ParsedBlocks::each(ParsedBlocks::of($post->post_content), static function (array $block) use ($page, $inside, &$done): array {
            if ($done || $block['blockName'] !== self::BLOCKS[$page]) {
                return $block;
            }
            $done = true;

            return ParsedBlocks::holding($block, $inside);
        }));
    }

    /**
     * The blocks with every part that holds nothing holding what it shows then, so that all there is can be moved.
     *
     * @param list<Block> $blocks
     *
     * @return list<Block>
     */
    private function opened(string $page, array $blocks): array
    {
        if ($blocks === []) {
            $blocks = ParsedBlocks::named(ParsedBlocks::of($this->layouts->of(self::BLOCKS[$page]) ?? ''));
        }
        $parts = $this->parts($page);

        return array_map(fn(array $block): array => $this->openedOne($block, $parts), $blocks);
    }

    /**
     * @param Block        $block
     * @param list<string> $parts
     *
     * @return Block
     */
    private function openedOne(array $block, array $parts): array
    {
        $name = $block['blockName'];
        $layout = $name !== null && \in_array($name, $parts, true) && ParsedBlocks::named(ParsedBlocks::inside($block)) === [] ? $this->layouts->of($name) : null;
        if ($layout !== null) {
            $block = ParsedBlocks::holding($block, ParsedBlocks::of($layout));
        }
        $block['innerBlocks'] = array_map(fn(array $inner): array => $this->openedOne($inner, $parts), ParsedBlocks::inside($block));

        return $block;
    }

    /**
     * The shop's blocks that belong to this page: those that say they stand in its block, or in one that does.
     *
     * @return list<string>
     */
    private function parts(string $page): array
    {
        $parts = [];
        $types = array_filter(\WP_Block_Type_Registry::get_instance()->get_all_registered(), static fn(\WP_Block_Type $type): bool => str_starts_with($type->name, 'orillacart/'));
        do {
            $before = \count($parts);
            foreach ($types as $type) {
                if (!\in_array($type->name, $parts, true) && array_intersect([...($type->parent ?? []), ...($type->ancestor ?? [])], [self::BLOCKS[$page], ...$parts]) !== []) {
                    $parts[] = $type->name;
                }
            }
        } while (\count($parts) > $before);
        $parts = [...$parts, ...(self::ALSO[$page] ?? [])];
        sort($parts);

        return $parts;
    }

    /** @return list<string> the parts the page's customers cannot do without */
    private function needed(string $page): array
    {
        $needed = [];
        foreach ($this->parts($page) as $part) {
            array_push($needed, ...$this->neededIn($part));
        }

        return $needed;
    }

    /** @return list<string> those the block's own layout locks in place */
    private function neededIn(string $block): array
    {
        $layout = $this->layouts->of($block);
        $needed = [];
        foreach ($layout === null ? [] : ParsedBlocks::all(ParsedBlocks::of($layout)) as $part) {
            $lock = $part['attrs']['lock'] ?? null;
            if (\is_array($lock) && ($lock['remove'] ?? false) === true && $part['blockName'] !== null) {
                $needed[] = $part['blockName'];
            }
        }

        return $needed;
    }

    /**
     * A block that holds parts nobody can buy without has each of them, in sight, and locked as the editor locks them.
     *
     * @param Block $block
     *
     * @return Block
     */
    private function withNeeded(array $block): array
    {
        $needed = $block['blockName'] === null || ParsedBlocks::named(ParsedBlocks::inside($block)) === [] ? [] : $this->neededIn($block['blockName']);
        if ($needed === []) {
            return $block;
        }
        $seen = array_column(self::seen(ParsedBlocks::inside($block)), 'blockName');
        $missing = array_values(array_diff($needed, $seen));
        if ($missing !== []) {
            throw new \InvalidArgumentException("Customers cannot order without these, so {$block['blockName']} holds each of them, not hidden: " . implode(', ', $missing) . '. They may stand anywhere in it.');
        }
        $block['innerBlocks'] = ParsedBlocks::each(ParsedBlocks::inside($block), static function (array $part) use ($needed): array {
            if (\in_array($part['blockName'], $needed, true)) {
                $lock = $part['attrs']['lock'] ?? null;
                $part['attrs']['lock'] = ['remove' => true] + (\is_array($lock) ? $lock : []);
            }

            return $part;
        });

        return $block;
    }

    /**
     * Every block among these that shows: not one that is hidden, nor one inside it.
     *
     * @param list<Block> $blocks
     *
     * @return list<Block>
     */
    private static function seen(array $blocks): array
    {
        $seen = [];
        foreach ($blocks as $block) {
            $about = $block['attrs']['metadata'] ?? null;
            if (!\is_array($about) || !isset($about['blockVisibility'])) {
                array_push($seen, $block, ...self::seen(ParsedBlocks::inside($block)));
            }
        }

        return $seen;
    }
}
