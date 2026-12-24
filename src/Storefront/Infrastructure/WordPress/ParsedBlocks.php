<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * Blocks as WordPress's parser gives them, their parts of the kinds it says.
 *
 * @phpstan-type Block array{blockName: string|null, attrs: array<array-key, mixed>, innerBlocks: list<array<mixed>>, innerHTML: string, innerContent: list<string|null>}
 */
final class ParsedBlocks
{
    /** @return list<Block> */
    public static function of(string $content): array
    {
        return array_map(self::shaped(...), array_values(parse_blocks($content)));
    }

    /**
     * Those directly inside it.
     *
     * @param Block $block
     *
     * @return list<Block>
     */
    public static function inside(array $block): array
    {
        return array_map(self::shaped(...), $block['innerBlocks']);
    }

    /**
     * Without the space between them, which is a block of no name.
     *
     * @param list<Block> $blocks
     *
     * @return list<Block>
     */
    public static function named(array $blocks): array
    {
        return array_values(array_filter($blocks, static fn(array $block): bool => $block['blockName'] !== null || trim($block['innerHTML']) !== ''));
    }

    /**
     * The block with these inside it and no HTML of its own, as the shop's blocks that hold others are saved.
     *
     * @param Block       $block
     * @param list<Block> $inside
     *
     * @return Block
     */
    public static function holding(array $block, array $inside): array
    {
        $block['innerBlocks'] = self::named($inside);
        $block['innerContent'] = [];
        foreach ($block['innerBlocks'] as $ignored) {
            array_push($block['innerContent'], "\n", null);
        }
        if ($block['innerBlocks'] !== []) {
            $block['innerContent'][] = "\n";
        }
        $block['innerHTML'] = implode('', array_filter($block['innerContent'], \is_string(...)));

        return $block;
    }

    /**
     * The blocks with each changed as told, the ones inside a block before the block itself.
     *
     * @param list<Block>             $blocks
     * @param \Closure(Block): Block  $change
     *
     * @return list<Block>
     */
    public static function each(array $blocks, \Closure $change): array
    {
        return array_map(static function (array $block) use ($change): array {
            $block['innerBlocks'] = self::each(self::inside($block), $change);

            return $change($block);
        }, $blocks);
    }

    /**
     * Every block among these, however deep, those that hold others before what they hold.
     *
     * @param list<Block> $blocks
     *
     * @return list<Block>
     */
    public static function all(array $blocks): array
    {
        $all = [];
        foreach ($blocks as $block) {
            array_push($all, $block, ...self::all(self::inside($block)));
        }

        return $all;
    }

    /** @param list<Block> $blocks */
    public static function written(array $blocks): string
    {
        return implode("\n\n", array_map(static fn(array $block): string => trim(serialize_block($block)), self::named($blocks)));
    }

    /**
     * @param array<mixed> $block
     *
     * @return Block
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
