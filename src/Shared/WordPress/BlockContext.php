<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * Where a block renders: the post the page, a Query Loop or a product card gives it (WordPress's postId
 * context), the blocks inside it as parse_blocks() gives them, and their HTML rendered with that context, empty for
 * a block that draws them itself (HoldsBlocks).
 */
final readonly class BlockContext
{
    /**
     * @param list<array<mixed>> $innerBlocks
     */
    public function __construct(
        public ?int $postId = null,
        public array $innerBlocks = [],
        public string $content = '',
        private ?string $postType = null,
    ) {}

    /** What WordPress gives a block's render callback. */
    public static function of(string $content, ?\WP_Block $block): self
    {
        $postId = $block?->context['postId'] ?? null;
        $postType = $block?->context['postType'] ?? null;
        $inner = $block?->parsed_block['innerBlocks'] ?? [];

        return new self(
            is_numeric($postId) && (int) $postId > 0 ? (int) $postId : null,
            \is_array($inner) ? array_values(array_filter($inner, \is_array(...))) : [],
            $content,
            \is_string($postType) ? $postType : null,
        );
    }

    /** The same blocks, showing this post. */
    public function about(int $postId, string $postType): self
    {
        return new self($postId, $this->innerBlocks, $this->content, $postType);
    }

    /** The blocks inside, or the layout's when there are none. */
    public function inside(string $layout): string
    {
        return $this->draw($this->innerBlocks === [] ? self::blocks($layout) : $this->innerBlocks);
    }

    /**
     * Of a block whose layout is one block for each state its page shows in turn: the state that is shown, and
     * whatever else is beside the states. A state the page does not hold is drawn as the layout has it, so a
     * page made by an import or a script never shows nothing.
     */
    public function state(string $state, string $layout): string
    {
        $states = self::blocks($layout);
        $names = array_column($states, 'blockName');
        $shown = array_values(array_filter($this->innerBlocks, static fn(array $block): bool => ($block['blockName'] ?? null) === $state || !\in_array($block['blockName'] ?? null, $names, true)));
        if (!\in_array($state, array_column($shown, 'blockName'), true)) {
            $shown = [...$shown, ...array_filter($states, static fn(array $block): bool => ($block['blockName'] ?? null) === $state)];
        }

        return $this->draw(array_values($shown));
    }

    /**
     * @return list<array<mixed>>
     */
    private static function blocks(string $layout): array
    {
        return array_values(array_filter(parse_blocks(HookedLayout::shown($layout)), static fn(array $block): bool => $block['blockName'] !== null));
    }

    /**
     * Renders the blocks as WordPress renders those inside any block, its filters included: inside one of a name
     * that is no block's, as WordPress's own post template does, so nothing is wrapped around them.
     *
     * @param list<array<mixed>> $blocks
     */
    private function draw(array $blocks): string
    {
        $around = array_filter(['postId' => $this->postId, 'postType' => $this->postType], static fn(int|string|null $value): bool => $value !== null);

        return new \WP_Block([
            'blockName' => 'core/null',
            'attrs' => [],
            'innerBlocks' => $blocks,
            'innerHTML' => '',
            'innerContent' => array_fill(0, \count($blocks), null),
        ], $around)->render(['dynamic' => false]);
    }
}
