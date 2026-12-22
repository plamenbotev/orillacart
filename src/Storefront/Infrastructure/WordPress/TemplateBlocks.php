<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * The blocks a template written by the assistant may be made of (design 85): an allow-list of WordPress's own, the shop's
 * and add-ons'. No raw HTML, shortcode or reusable block. A block outside the list stays only as the template
 * has it already, such as one its owner put there in the site editor. What is kept is what was checked, written anew.
 */
final class TemplateBlocks
{
    /** WordPress's: layout, text, pictures, and what a product's or a category's own page is made of. */
    private const array CORE = [
        'core/accordion', 'core/accordion-heading', 'core/accordion-item', 'core/accordion-panel', 'core/breadcrumbs', 'core/button', 'core/buttons',
        'core/column', 'core/columns', 'core/cover', 'core/details', 'core/gallery', 'core/group', 'core/heading', 'core/image', 'core/list',
        'core/list-item', 'core/media-text', 'core/paragraph', 'core/post-content', 'core/post-excerpt', 'core/post-featured-image', 'core/post-terms',
        'core/post-title', 'core/pullquote', 'core/query-title', 'core/quote', 'core/separator', 'core/spacer', 'core/table', 'core/template-part',
        'core/term-count', 'core/term-description', 'core/term-name',
    ];
    /** The shop's. Not the cart, checkout, account and withdrawal: a page is kept private by the blocks in it, not in its template. */
    private const array SHOP = [
        'orillacart/active-filters', 'orillacart/add-to-cart', 'orillacart/breadcrumbs', 'orillacart/currency-switcher', 'orillacart/delivery-estimate',
        'orillacart/free-shipping-progress', 'orillacart/legal-notice', 'orillacart/product', 'orillacart/product-brands', 'orillacart/product-button',
        'orillacart/product-card', 'orillacart/product-categories', 'orillacart/product-downloads', 'orillacart/product-excerpt',
        'orillacart/product-filters', 'orillacart/product-gallery', 'orillacart/product-image', 'orillacart/product-price', 'orillacart/product-promotions',
        'orillacart/product-rating', 'orillacart/product-reviews', 'orillacart/product-search', 'orillacart/product-share', 'orillacart/product-sku',
        'orillacart/product-specifications', 'orillacart/product-stock', 'orillacart/product-title', 'orillacart/products', 'orillacart/products-count',
        'orillacart/products-pagination', 'orillacart/products-sort', 'orillacart/promotion-progress', 'orillacart/recently-viewed',
        'orillacart/related-products', 'orillacart/shipping-payment', 'orillacart/store-notice',
    ];
    private const array PART_TAGS = ['header', 'footer', 'main', 'section', 'article', 'aside', 'div'];
    /** Add-ons' blocks, which the shop registers for them. */
    private const string ADD_ONS = 'orillacart-addon/';

    /**
     * @param string $current the template as it is, whose own other blocks may stay unchanged
     *
     * @return string the blocks as they may be saved
     *
     * @throws \InvalidArgumentException for what is no block, or none a template may have
     */
    public static function checked(string $content, string $current): string
    {
        $kept = [];
        self::others(self::parsed($current), $kept);
        $blocks = self::parsed($content);
        if (array_all($blocks, static fn(array $block): bool => $block['blockName'] === null && trim($block['innerHTML']) === '')) {
            throw new \InvalidArgumentException('The content has no blocks.');
        }

        return serialize_blocks(array_map(static fn(array $block): array => self::block($block, $kept), $blocks));
    }

    /**
     * What the blocks are, one a line, as an owner reads it: each block's name as the editor has it, its settings, its links and
     * its text, those inside another further in.
     */
    public static function outline(string $content): string
    {
        return implode("\n", self::lines(self::parsed($content), ''));
    }

    /** @return list<string> the names a template may use on this site, for whoever writes one */
    public static function names(): array
    {
        return array_values(array_filter(array_map(strval(...), array_keys(\WP_Block_Type_Registry::get_instance()->get_all_registered())), self::allowed(...)));
    }

    /**
     * @param array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>} $block
     * @param array<string, true>                                                                                                                                $kept
     *
     * @return array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}
     */
    private static function block(array $block, array $kept): array
    {
        $name = $block['blockName'];
        if ($name === null) {
            if (trim($block['innerHTML']) !== '') {
                throw new \InvalidArgumentException('This stands outside any block: "' . mb_substr(trim($block['innerHTML']), 0, 80) . '". A template is made of blocks alone.');
            }

            return $block;
        }
        $allowed = self::allowed($name);
        if (!$allowed && !isset($kept[serialize_block($block)])) {
            throw new \InvalidArgumentException("The block {$name} may not be put into a template here, or this site does not have it. Those that may: " . implode(', ', self::names()) . '.');
        }
        if ($name === 'core/template-part') {
            self::refuseOtherPart($block['attrs']);
        }
        $written = serialize_block($block);
        $block['attrs'] = self::cleaned($block['attrs']);
        $block['innerContent'] = array_map(static fn(?string $html): ?string => $html === null ? null : wp_kses($html, 'post'), $block['innerContent']);
        $block['innerBlocks'] = array_map(static fn(array $inner): array => self::block(self::shaped($inner), $kept), $block['innerBlocks']);
        if (!$allowed && serialize_block($block) !== $written) {
            throw new \InvalidArgumentException("The template has a block ({$name}) with code only a person may save: change this template in the site editor.");
        }

        return $block;
    }

    private static function allowed(string $name): bool
    {
        return (\in_array($name, self::CORE, true) || \in_array($name, self::SHOP, true) || str_starts_with($name, self::ADD_ONS))
            && \WP_Block_Type_Registry::get_instance()->is_registered($name);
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
     * The template's own blocks that are not on the list, each as it is written.
     *
     * @param list<array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}> $blocks
     * @param array<string, true>                                                                                                                                      $kept
     */
    private static function others(array $blocks, array &$kept): void
    {
        foreach ($blocks as $block) {
            if ($block['blockName'] !== null && !self::allowed($block['blockName'])) {
                $kept[serialize_block($block)] = true;
            }
            self::others(array_map(self::shaped(...), $block['innerBlocks']), $kept);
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
            if ($block['blockName'] === null) {
                continue;
            }
            $title = \WP_Block_Type_Registry::get_instance()->get_registered($block['blockName'])->title ?? '';
            $html = implode('', array_filter($block['innerContent'], \is_string(...)));
            $links = [];
            $tags = new \WP_HTML_Tag_Processor($html);
            while ($tags->next_tag()) {
                foreach (['href', 'src'] as $attribute) {
                    $address = $tags->get_attribute($attribute);
                    if (\is_string($address) && $address !== '') {
                        $links[] = $address;
                    }
                }
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
            $lines[] = $indent . '- ' . ($title === '' ? $block['blockName'] : $title)
                . ($text === '' ? '' : ': "' . $text . '"')
                . ($links === [] ? '' : ' → ' . implode(', ', $links))
                . ($block['attrs'] === [] ? '' : ' ' . wp_json_encode($block['attrs'], \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
            array_push($lines, ...self::lines(array_map(self::shaped(...), $block['innerBlocks']), $indent . '  '));
        }

        return $lines;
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
