<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockMarkup;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductsOnPage;

/**
 * The products of a Products block: its Product card drawn for each of them in a grid, or its Product row for each in
 * a list, with the product as theirs.
 */
final readonly class ProductsListBlock implements HoldsBlocks
{
    public function __construct(
        private ProductsOnPage $page,
        private ProductTranslations $translations,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return 'orillacart/products-list';
    }

    public function layout(): string
    {
        return BlockMarkup::of(ProductCardBlock::name(), ProductRowBlock::name());
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $listing = $this->page->listing();
        if ($listing === null) {
            return '';
        }
        $layout = $listing->scope->shownAs($listing->choices);

        return $this->templates->render('storefront/_products_list.html.twig', [
            'layout' => $layout,
            'products' => $this->drawn(self::one($context, $layout === 'list' ? ProductRowBlock::name() : ProductCardBlock::name()), $listing->products),
        ]);
    }

    /**
     * The card or row the owner arranged; an empty one, which draws its default layout, where there is none.
     *
     * @return array{blockName: string, attrs: array<mixed>, innerBlocks: array<mixed>, innerHTML: string, innerContent: array<mixed>}
     */
    private static function one(BlockContext $context, string $name): array
    {
        $block = array_find($context->innerBlocks, static fn(array $inner): bool => ($inner['blockName'] ?? null) === $name) ?? [];

        return [
            'blockName' => $name,
            'attrs' => \is_array($block['attrs'] ?? null) ? $block['attrs'] : [],
            'innerBlocks' => \is_array($block['innerBlocks'] ?? null) ? $block['innerBlocks'] : [],
            'innerHTML' => \is_string($block['innerHTML'] ?? null) ? $block['innerHTML'] : '',
            'innerContent' => \is_array($block['innerContent'] ?? null) ? $block['innerContent'] : [],
        ];
    }

    /**
     * @param array{blockName: string, attrs: array<mixed>, innerBlocks: array<mixed>, innerHTML: string, innerContent: array<mixed>} $one
     * @param list<int> $ids
     *
     * @return list<array{id: int, html: string}>
     */
    private function drawn(array $one, array $ids): array
    {
        $html = [];
        // Core blocks such as Post title read the global post, as WordPress's Query Loop sets it for each.
        global $post;
        foreach ($ids as $id) {
            // The card shows the product's translation in the shopper's language; its blocks sell the original.
            $shown = $this->translations->shown($id);
            $post = get_post($shown);
            if (!$post instanceof \WP_Post) {
                continue;
            }
            setup_postdata($post);
            $html[] = ['id' => $id, 'html' => new \WP_Block($one, ['postId' => $shown, 'postType' => ProductPostType::NAME])->render()];
        }
        wp_reset_postdata();

        return $html;
    }
}
