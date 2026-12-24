<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * What a block may look like for the editor to open it: the settings it has, the blocks it stands in, and the element
 * its HTML is. For whoever writes blocks without the editor, which would make no others.
 *
 * @phpstan-import-type Block from ParsedBlocks
 */
final class BlockShape
{
    /** The element WordPress's blocks are saved as, and the class it has. Any other of the list is drawn by the server and has no HTML. */
    private const array ELEMENTS = [
        'core/accordion' => [['div'], 'wp-block-accordion'],
        'core/accordion-heading' => [['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], 'wp-block-accordion-heading'],
        'core/accordion-item' => [['div'], 'wp-block-accordion-item'],
        'core/accordion-panel' => [['div'], 'wp-block-accordion-panel'],
        'core/audio' => [['figure'], 'wp-block-audio'],
        'core/button' => [['div'], 'wp-block-button'],
        'core/buttons' => [['div'], 'wp-block-buttons'],
        'core/code' => [['pre'], 'wp-block-code'],
        'core/column' => [['div'], 'wp-block-column'],
        'core/columns' => [['div'], 'wp-block-columns'],
        'core/cover' => [['div', 'header', 'main', 'section', 'article', 'aside', 'footer'], 'wp-block-cover'],
        'core/details' => [['details'], 'wp-block-details'],
        'core/file' => [['div'], 'wp-block-file'],
        'core/gallery' => [['figure'], 'wp-block-gallery'],
        'core/group' => [['div', 'header', 'main', 'section', 'article', 'aside', 'footer'], 'wp-block-group'],
        'core/heading' => [['h1', 'h2', 'h3', 'h4', 'h5', 'h6'], 'wp-block-heading'],
        'core/image' => [['figure'], 'wp-block-image'],
        'core/list' => [['ul', 'ol'], 'wp-block-list'],
        'core/list-item' => [['li'], null],
        'core/media-text' => [['div'], 'wp-block-media-text'],
        'core/paragraph' => [['p'], null],
        'core/preformatted' => [['pre'], 'wp-block-preformatted'],
        'core/pullquote' => [['figure'], 'wp-block-pullquote'],
        'core/quote' => [['blockquote'], 'wp-block-quote'],
        'core/separator' => [['hr', 'div'], 'wp-block-separator'],
        'core/social-links' => [['ul'], 'wp-block-social-links'],
        'core/spacer' => [['div'], 'wp-block-spacer'],
        'core/table' => [['figure'], 'wp-block-table'],
        'core/verse' => [['pre'], 'wp-block-verse'],
        'core/video' => [['figure'], 'wp-block-video'],
    ];
    private const array EMPTY_TAGS = ['AREA', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'SOURCE', 'TRACK', 'WBR'];
    /** The kinds of value WordPress can check a setting against. */
    private const array KINDS = ['array', 'boolean', 'integer', 'null', 'number', 'object', 'string'];
    /** Settings a newer WordPress keeps elsewhere, which its editor still opens and an older one needs. */
    private const array FORMER = ['core/heading' => ['textAlign' => ['type' => 'string']]];
    /** Settings that are the editor's own. */
    private const array EDITORS = ['lock', 'metadata', 'preview'];

    /**
     * What is wrong with where the block stands; null when nothing is.
     *
     * @param list<string> $within the blocks it is inside, the outermost first
     */
    public static function misplaced(string $name, array $within): ?string
    {
        $type = \WP_Block_Type_Registry::get_instance()->get_registered($name);
        if (\is_array($type?->parent) && $type->parent !== [] && !\in_array(end($within), $type->parent, true)) {
            return "The block {$name} stands directly inside " . implode(' or ', $type->parent) . ' and nowhere else.';
        }
        if (\is_array($type?->ancestor) && $type->ancestor !== [] && array_intersect($type->ancestor, $within) === []) {
            return "The block {$name} stands inside " . implode(' or ', $type->ancestor) . ', at any depth, and nowhere else.';
        }

        return null;
    }

    /**
     * What is wrong with the block's settings or its own HTML; null when nothing is.
     *
     * @param Block $block
     */
    public static function problem(string $name, array $block): ?string
    {
        $known = self::settings($name) + (self::FORMER[$name] ?? []);
        foreach ($block['attrs'] as $setting => $value) {
            if (!isset($known[$setting])) {
                return "The block {$name} has no setting \"{$setting}\". It has: " . implode(', ', array_keys($known)) . '.';
            }
            $schema = self::schema($known[$setting]);
            $valid = $schema === [] ? true : rest_validate_value_from_schema($value, $schema, (string) $setting);
            if ($valid instanceof \WP_Error) {
                return "The block {$name}: " . $valid->get_error_message() . ' show_blocks gives its settings.';
            }
        }

        return self::problemOfHtml($name, $block);
    }

    /**
     * What a block is, for whoever writes one.
     *
     * @return array<string, mixed>
     */
    public static function about(string $name): array
    {
        $type = \WP_Block_Type_Registry::get_instance()->get_registered($name);
        $settings = [];
        foreach (array_diff_key(self::settings($name), array_fill_keys(self::EDITORS, true)) as $setting => $schema) {
            $settings[$setting] = array_intersect_key($schema, ['type' => true, 'enum' => true, 'default' => true]);
        }

        return array_filter([
            'name' => $name,
            'title' => $type->title ?? '',
            'description' => $type->description ?? '',
            'stands_in' => $type->parent ?? null,
            'stands_within' => $type->ancestor ?? null,
            'settings' => $settings,
            'html' => match (true) {
                isset(self::ELEMENTS[$name]) => self::element($name),
                str_starts_with($name, 'orillacart-addon/') => null,
                default => 'none: the server draws it',
            },
        ], static fn(mixed $value): bool => $value !== null && $value !== '');
    }

    private static function element(string $name): string
    {
        [$names, $class] = self::ELEMENTS[$name];

        return 'one element, <' . implode('> or <', $names) . '>' . ($class === null ? '' : ", with the class {$class}");
    }

    /** @return array<string, array<string, mixed>> the block's settings, each with its kind and what it may be */
    private static function settings(string $name): array
    {
        $settings = [];
        foreach (\WP_Block_Type_Registry::get_instance()->get_registered($name)?->get_attributes() ?? [] as $setting => $schema) {
            $settings[(string) $setting] = \is_array($schema) ? array_filter($schema, \is_string(...), \ARRAY_FILTER_USE_KEY) : [];
        }

        return $settings;
    }

    /**
     * @param array<string, mixed> $setting
     *
     * @return array<string, mixed> empty where WordPress has no kind to check it against
     */
    private static function schema(array $setting): array
    {
        $kinds = (array) ($setting['type'] ?? []);

        return $kinds !== [] && array_all($kinds, static fn(mixed $kind): bool => \in_array($kind, self::KINDS, true)) ? array_intersect_key($setting, ['type' => true, 'enum' => true]) : [];
    }

    /** @param Block $block */
    private static function problemOfHtml(string $name, array $block): ?string
    {
        $html = implode('', array_filter($block['innerContent'], \is_string(...)));
        $element = self::ELEMENTS[$name] ?? null;
        if ($element === null) {
            return str_starts_with($name, 'orillacart-addon/') || trim($html) === '' ? null : "The block {$name} has no HTML of its own, as the server draws it: write it as <!-- wp:{$name} /-->, or with blocks alone inside it.";
        }
        [$names, $class] = $element;
        $tags = new \WP_HTML_Tag_Processor($html);
        $tag = $tags->next_tag() ? strtolower((string) $tags->get_tag()) : '';
        if (!\in_array($tag, $names, true) || !str_starts_with(ltrim($html), '<')) {
            return "The HTML of the block {$name} is " . self::element($name) . ', with everything of it inside.';
        }
        $level = $block['attrs']['level'] ?? 2;
        if ($name === 'core/heading' && $tag !== 'h' . (\is_int($level) ? $level : 2)) {
            return "The block core/heading is an <{$tag}>: its setting level says another.";
        }
        $wanted = array_filter([$class, ...explode(' ', \is_string($block['attrs']['className'] ?? null) ? $block['attrs']['className'] : ''), ...(\in_array($block['attrs']['align'] ?? null, ['wide', 'full'], true) ? ['align' . $block['attrs']['align']] : [])], static fn(?string $one): bool => $one !== null && $one !== '');
        foreach ($wanted as $one) {
            if ($tags->has_class($one) !== true) {
                return "The first element of the block {$name} lacks the class \"{$one}\", by which the editor knows it.";
            }
        }

        return self::closed($html) ? null : "The HTML of the block {$name} does not close each of its elements in order.";
    }

    private static function closed(string $html): bool
    {
        $open = [];
        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag(['tag_closers' => 'visit'])) {
            $tag = $tags->get_tag();
            if (\in_array($tag, self::EMPTY_TAGS, true)) {
                continue;
            }
            if (!$tags->is_tag_closer()) {
                $open[] = $tag;
            } elseif (array_pop($open) !== $tag) {
                return false;
            }
        }

        return $open === [];
    }
}
