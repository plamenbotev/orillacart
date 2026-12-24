<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\OwnSites;
use Uri\WhatWg\Url;

/**
 * What the assistant may write into the shop's templates, pages and product texts, and how it is told to the owner
 * (design 85): an allow-list of WordPress's blocks, the shop's and add-ons'. No raw HTML, shortcode or reusable block. What
 * was there before stays as it is, such as a block its owner put there in the editor. What is kept is what was
 * checked, written anew, and checking it again changes nothing: cleaning can make a block of what was none.
 * Pictures, films and files come from the shop's own site: one elsewhere tells whoever runs it what its address
 * holds, as soon as the owner looks at a draft. A link may lead anywhere, as only who follows it goes there.
 */
final readonly class WrittenBlocks
{
    /** WordPress's: layout, text, pictures, and what a product's or a category's own page is made of. */
    private const array CORE = [
        'core/accordion', 'core/accordion-heading', 'core/accordion-item', 'core/accordion-panel', 'core/breadcrumbs', 'core/button', 'core/buttons',
        'core/column', 'core/columns', 'core/cover', 'core/details', 'core/gallery', 'core/group', 'core/heading', 'core/image', 'core/list',
        'core/list-item', 'core/media-text', 'core/paragraph', 'core/post-content', 'core/post-excerpt', 'core/post-featured-image', 'core/post-terms',
        'core/post-title', 'core/pullquote', 'core/query-title', 'core/quote', 'core/separator', 'core/spacer', 'core/table', 'core/template-part',
        'core/term-count', 'core/term-description', 'core/term-name', 'core/audio', 'core/code', 'core/file', 'core/preformatted',
        'core/social-link', 'core/social-links', 'core/verse', 'core/video',
    ];
    /** The shop's. Not the cart, checkout, account and withdrawal: a page is kept private by the blocks in it, not in its template. */
    private const array SHOP = [
        'orillacart/active-filters', 'orillacart/add-to-cart', 'orillacart/add-to-cart-button', 'orillacart/breadcrumbs', 'orillacart/currency-switcher', 'orillacart/delivery-estimate',
        'orillacart/free-shipping-progress', 'orillacart/legal-notice', 'orillacart/product', 'orillacart/product-brands', 'orillacart/product-button',
        'orillacart/product-back-in-stock', 'orillacart/product-choices', 'orillacart/product-contents', 'orillacart/product-personalisation',
        'orillacart/product-quantity', 'orillacart/product-wishlist',
        'orillacart/product-card', 'orillacart/product-categories', 'orillacart/product-downloads', 'orillacart/product-excerpt',
        'orillacart/product-filters', 'orillacart/product-gallery', 'orillacart/product-image', 'orillacart/product-price', 'orillacart/product-promotions',
        'orillacart/product-rating', 'orillacart/product-reviews', 'orillacart/product-row', 'orillacart/product-search', 'orillacart/product-share', 'orillacart/product-sku',
        'orillacart/product-specifications', 'orillacart/product-stock', 'orillacart/product-title', 'orillacart/products', 'orillacart/products-categories', 'orillacart/products-count', 'orillacart/products-layouts', 'orillacart/products-list', 'orillacart/products-none',
        'orillacart/products-pagination', 'orillacart/products-sort', 'orillacart/promotion-progress', 'orillacart/recently-viewed',
        'orillacart/related-products', 'orillacart/shipping-payment', 'orillacart/store-notice',
    ];
    private const array PART_TAGS = ['header', 'footer', 'main', 'section', 'article', 'aside', 'div'];
    /** The data attributes WordPress's blocks write; any other may be read by a script as an order. */
    private const array DATA = ['data-align', 'data-full-url', 'data-id', 'data-link', 'data-object-fit', 'data-object-position'];
    /** Add-ons' blocks, which the shop registers for them. */
    private const string ADD_ONS = 'orillacart-addon/';

    public function __construct(private OwnSites $sites) {}

    /**
     * A template's: blocks alone.
     *
     * @param string $current the template as it is
     *
     * @throws \InvalidArgumentException for what is no block, or none it may have
     */
    public function template(string $content, string $current): string
    {
        if (array_all(self::parsed($content), static fn(array $block): bool => $block['blockName'] === null && trim($block['innerHTML']) === '')) {
            throw new \InvalidArgumentException('The content has no blocks.');
        }

        return $this->checked($content, $current, false);
    }

    /**
     * A page's or a product's: blocks, and text outside them.
     *
     * @param string $current the text as it is
     *
     * @throws \InvalidArgumentException for a block it may not have
     */
    public function page(string $content, string $current): string
    {
        return $this->checked($content, $current, true);
    }

    /**
     * What the content is, one block a line, as an owner reads it: each block's name as the editor has it, its text,
     * its links, what else its HTML says and its settings, those inside another further in. Its mark at the end stands for
     * all of it, so a yes is for exactly this.
     */
    public static function told(string $content): string
    {
        return implode("\n", [...self::lines(self::parsed($content), ''), '(' . substr(hash('sha256', $content), 0, 12) . ')']);
    }

    /** @return list<string> the names a template may use on this site, for whoever writes one */
    public static function names(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys(\WP_Block_Type_Registry::get_instance()->get_all_registered())), self::allowed(...)));
    }

    private function checked(string $content, string $current, bool $loose): string
    {
        $kept = [];
        $fetched = [];
        self::all(self::parsed($current), $kept, $fetched);
        $own = new Addresses($this->sites, static fn(): array => []);
        $isOurs = fn(string $address): bool => isset($fetched[$address]) || !$this->isOfTheWeb($address) || $own->allows($address);
        $write = static fn(string $text): string => serialize_blocks(array_map(static fn(array $block): array => self::block($block, $kept, $loose, $isOurs), self::parsed($text)));
        $written = $write($content);
        if ($write($written) !== $written) {
            throw new \InvalidArgumentException('The content has HTML that reads one way before it is cleaned and another after: write it plainly.');
        }

        return $written;
    }

    /**
     * @param array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>} $block
     * @param array<string, true> $kept
     * @param \Closure(string): bool $isOurs whether an address the block fetches is one it may
     *
     * @return array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}
     */
    private static function block(array $block, array $kept, bool $loose, \Closure $isOurs): array
    {
        $name = $block['blockName'];
        $as = serialize_block($block);
        if (($name === null && trim($as) === '') || (isset($kept[$as]) && serialize_block(self::clean($block)) === $as)) {
            return $block;
        }
        if ($name === null && !$loose) {
            throw new \InvalidArgumentException('This stands outside any block: "' . mb_substr(trim($block['innerHTML']), 0, 80) . '". A template is made of blocks alone.');
        }
        if ($name !== null && !self::allowed($name)) {
            throw new \InvalidArgumentException(isset($kept[$as])
                ? "There is a block here ({$name}) with code only a person may save: make this change in the editor."
                : "The block {$name} may not be written here, or this site does not have it. Those that may: " . implode(', ', self::names()) . '.');
        }
        if ($name === 'core/template-part') {
            self::refuseOtherPart($block['attrs']);
        }
        if (self::hasBracket($block['attrs'])) {
            throw new \InvalidArgumentException("A setting of the block {$name} has a \"[\" in its text, which may be a shortcode: leave it out.");
        }
        self::refuseAddress($name, $block['attrs']);
        $html = [];
        foreach ($block['innerContent'] as $part) {
            if ($part !== null && preg_match('/<[!?]|--!?>/', $part) === 1) {
                throw new \InvalidArgumentException('There is a comment in the HTML of ' . ($name ?? 'the text') . ', which would not show: leave it out.');
            }
            // A bracket as text, in the form this WordPress gives it: no shortcode is run from it.
            $html[] = $part === null ? null : wp_kses_normalize_entities(self::unfetched(str_replace(['[', ']'], ['&#91;', '&#93;'], self::html($part))));
        }
        $block['attrs'] = self::cleaned($block['attrs']);
        $style = $block['attrs']['style'] ?? null;
        if (\is_array($style) && \array_key_exists('css', $style)) {
            throw new \InvalidArgumentException("The block {$name} has CSS of its own, which only a person may write, in the editor: use its settings for colours and spacing.");
        }
        $elsewhere = array_find(FetchedAddresses::of($name, $block['attrs'], $html), static fn(string $address): bool => !$isOurs($address));
        if ($elsewhere !== null) {
            throw new \InvalidArgumentException('Pictures, films and files come from the shop\'s own site, and this is elsewhere: "' . mb_substr($elsewhere, 0, 120) . '". Put a picture into the media library with upload_image and use the address it gives; a link may lead anywhere.');
        }
        $block['innerContent'] = $html;
        $block['innerHTML'] = implode('', $html);
        $block['innerBlocks'] = array_map(static fn(array $inner): array => self::block(self::shaped($inner), $kept, $loose, $isOurs), $block['innerBlocks']);

        return $block;
    }

    /** Whether a browser on a page of the shop would ask a web server for it: what is not an address is of the shop's own. */
    private function isOfTheWeb(string $address): bool
    {
        $home = Url::parse($this->sites->home());

        return \in_array(($home === null ? Url::parse($address) : Url::parse($address, $home))?->getScheme(), ['http', 'https'], true);
    }

    /** An address standing in the text reads the same, but WordPress does not fetch it to show what is there (an embed). */
    private static function unfetched(string $html): string
    {
        return (string) preg_replace_callback('#<[^>]*>|https?:(?=//)#i', static fn(array $found): string => str_starts_with($found[0], '<') ? $found[0] : substr($found[0], 0, -1) . '&#058;', $html);
    }

    /** @param array<array-key, mixed> $settings */
    private static function hasBracket(array $settings): bool
    {
        return array_any($settings, static fn(mixed $value): bool => \is_array($value) ? self::hasBracket($value) : \is_string($value) && str_contains($value, '['));
    }

    /**
     * A setting named as an address holds one of the web, of mail or of a telephone, or one without a scheme.
     *
     * @param array<array-key, mixed> $settings
     */
    private static function refuseAddress(?string $block, array $settings): void
    {
        foreach ($settings as $name => $value) {
            if (\is_array($value)) {
                self::refuseAddress($block, $value);
            } elseif (\is_string($value) && preg_match('/url|href|src|link|poster/i', (string) $name) === 1 && wp_kses_bad_protocol($value, ['http', 'https', 'mailto', 'tel']) !== $value) {
                throw new \InvalidArgumentException("The setting {$name} of the block {$block} is not an address a page may have: use https://….");
            }
        }
    }

    /**
     * A block cleaned as WordPress cleans it when it is saved, and no more.
     *
     * @param array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>} $block
     *
     * @return array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}
     */
    private static function clean(array $block): array
    {
        $block['attrs'] = self::cleaned($block['attrs']);
        $block['innerContent'] = array_map(static fn(?string $html): ?string => $html === null ? null : wp_kses($html, 'post'), $block['innerContent']);
        $block['innerHTML'] = implode('', $block['innerContent']);
        $block['innerBlocks'] = array_map(static fn(array $inner): array => self::clean(self::shaped($inner)), $block['innerBlocks']);

        return $block;
    }

    /** HTML as a post's may be, without the data attributes a script could take for its own. */
    private static function html(string $html): string
    {
        $allowed = [];
        foreach (wp_kses_allowed_html('post') as $tag => $attributes) {
            $attributes = \is_array($attributes) ? $attributes : [];
            unset($attributes['data-*']);
            $allowed[$tag] = $attributes + array_fill_keys(self::DATA, true);
        }

        return wp_kses($html, $allowed);
    }

    /**
     * A block's settings with the HTML in them as a post's may be.
     *
     * @param array<array-key, mixed> $settings
     *
     * @return array<array-key, mixed>
     */
    private static function cleaned(array $settings): array
    {
        $cleaned = [];
        foreach ($settings as $name => $value) {
            $cleaned[\is_string($name) ? wp_kses($name, 'post') : $name] = match (true) {
                \is_array($value) => self::cleaned($value),
                \is_string($value) => wp_kses($value, 'post'),
                default => $value,
            };
        }

        return $cleaned;
    }

    private static function allowed(string $name): bool
    {
        return (\in_array($name, self::CORE, true) || \in_array($name, self::SHOP, true) || str_starts_with($name, self::ADD_ONS))
            && \WP_Block_Type_Registry::get_instance()->is_registered($name);
    }

    /** @param array<array-key, mixed> $attributes */
    private static function refuseOtherPart(array $attributes): void
    {
        if (!\in_array($attributes['tagName'] ?? 'div', self::PART_TAGS, true)) {
            throw new \InvalidArgumentException('A template part\'s tagName is one of ' . implode(', ', self::PART_TAGS) . '.');
        }
        $slug = $attributes['slug'] ?? null;
        $theme = $attributes['theme'] ?? get_stylesheet();
        if (!\is_string($slug) || $theme !== get_stylesheet() || !get_block_template($theme . '//' . $slug, 'wp_template_part') instanceof \WP_Block_Template) {
            throw new \InvalidArgumentException('The theme has no template part ' . (\is_string($slug) ? "\"{$slug}\"" : 'without a slug') . '.');
        }
    }

    /**
     * Every part of what is there now, each as it is written, and the addresses it fetches.
     *
     * @param list<array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}> $blocks
     * @param array<string, true> $kept
     * @param array<array-key, true> $fetched
     */
    private static function all(array $blocks, array &$kept, array &$fetched): void
    {
        foreach ($blocks as $block) {
            $kept[serialize_block($block)] = true;
            $fetched += array_fill_keys(FetchedAddresses::of($block['blockName'], $block['attrs'], $block['innerContent']), true);
            self::all(array_map(self::shaped(...), $block['innerBlocks']), $kept, $fetched);
        }
    }

    /**
     * @param list<array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}> $blocks
     *
     * @return list<string>
     */
    private static function lines(array $blocks, string $indent): array
    {
        $lines = [];
        foreach ($blocks as $block) {
            $html = implode('', array_filter($block['innerContent'], \is_string(...)));
            $name = $block['blockName'];
            if ($name === null) {
                foreach ([...self::text($html), ...self::shown($html)] as $line) {
                    $lines[] = $indent . $line;
                }
                continue;
            }
            $title = \WP_Block_Type_Registry::get_instance()->get_registered($name)->title ?? '';
            $text = implode(' / ', self::text($html));
            $lines[] = $indent . '- ' . ($title === '' ? $name : $title)
                . ($text === '' ? '' : ': "' . $text . '"')
                . implode('', array_map(static fn(string $line): string => ' ' . $line, self::shown($html)))
                . ($block['attrs'] === [] ? '' : ' ' . wp_json_encode($block['attrs'], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
            array_push($lines, ...self::lines(array_map(self::shaped(...), $block['innerBlocks']), $indent . '  '));
        }

        return $lines;
    }

    /**
     * The words of some HTML, a line for each paragraph, heading, list item or cell.
     *
     * @return list<string>
     */
    private static function text(string $html): array
    {
        // The source's own line breaks are not the page's.
        $flat = (string) preg_replace('/\s+/u', ' ', $html);
        $broken = (string) preg_replace('#</(p|h[1-6]|li|div|blockquote|tr|td|th|dt|dd|figcaption|summary)>|<br\s*/?>#i', "$0\n", $flat);
        $lines = [];
        foreach (explode("\n", wp_strip_all_tags($broken)) as $line) {
            $line = trim((string) preg_replace('/[ \t\x{00a0}]+/u', ' ', html_entity_decode($line, \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * What the tags of some HTML say besides its words: where its links and pictures lead, and every attribute but the classes.
     *
     * @return list<string>
     */
    private static function shown(string $html): array
    {
        $shown = [];
        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            foreach ($tags->get_attribute_names_with_prefix('') ?? [] as $name) {
                $value = $tags->get_attribute($name);
                if ($name === 'class' || $value === null || $value === '') {
                    continue;
                }
                $shown[] = \in_array($name, ['href', 'src'], true) ? "→ {$value}" : $name . ($value === true ? '' : "=\"{$value}\"");
            }
        }

        return $shown;
    }

    /** @return list<array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}> */
    private static function parsed(string $content): array
    {
        return array_map(self::shaped(...), array_values(parse_blocks($content)));
    }

    /**
     * A block as WordPress's parser gives it, its parts of the kinds it says.
     *
     * @param array<mixed> $block
     *
     * @return array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}
     */
    private static function shaped(array $block): array
    {
        return [
            'blockName' => \is_string($block['blockName'] ?? null) ? $block['blockName'] : null,
            'attrs' => \is_array($block['attrs'] ?? null) ? $block['attrs'] : [],
            'innerBlocks' => array_values(array_filter(\is_array($block['innerBlocks'] ?? null) ? $block['innerBlocks'] : [], \is_array(...))),
            'innerHTML' => \is_string($block['innerHTML'] ?? null) ? $block['innerHTML'] : '',
            'innerContent' => array_map(static fn(mixed $html): ?string => \is_string($html) ? $html : null, array_values(\is_array($block['innerContent'] ?? null) ? $block['innerContent'] : [])),
        ];
    }
}
