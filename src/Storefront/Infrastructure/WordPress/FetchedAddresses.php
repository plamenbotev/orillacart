<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * The addresses a browser may fetch when a block is shown: its pictures, films, sounds and files. Everything its HTML
 * and settings hold counts, but for what is named here as fetched only by who follows it.
 */
final class FetchedAddresses
{
    /** The settings that are links, by block: any other address in a setting is fetched. */
    private const array LINKS = [
        'core/button' => ['url'],
        'core/file' => ['textLinkHref'],
        'core/image' => ['href'],
        'core/media-text' => ['href', 'mediaLink'],
        'core/social-link' => ['url'],
    ];
    /** The attributes that are words or a source to look up, on any tag. */
    private const array WORDS = ['alt', 'aria-label', 'cite', 'class', 'data-link', 'id', 'title'];

    /**
     * Those of the block itself, not of the ones inside it.
     *
     * @param array<array-key, mixed> $settings
     * @param list<string|null>       $html
     *
     * @return list<string> as they are written; one that is no address reads as one of the shop's own site
     */
    public static function of(?string $block, array $settings, array $html): array
    {
        $links = self::LINKS[$block ?? ''] ?? [];

        return [
            ...self::inSettings(array_diff_key($settings, array_fill_keys($links, true))),
            ...array_merge(...array_map(self::inHtml(...), array_values(array_filter($html, \is_string(...))))),
        ];
    }

    /**
     * @param array<array-key, mixed> $settings
     *
     * @return list<string>
     */
    private static function inSettings(array $settings): array
    {
        $found = [];
        foreach ($settings as $value) {
            if (\is_array($value)) {
                array_push($found, ...self::inSettings($value));
            } elseif (\is_string($value)) {
                array_push($found, $value, ...self::inStyle($value), ...self::inHtml($value));
            }
        }

        return $found;
    }

    /** @return list<string> */
    private static function inHtml(string $html): array
    {
        $found = [];
        $tags = new \WP_HTML_Tag_Processor($html);
        while ($tags->next_tag()) {
            foreach ($tags->get_attribute_names_with_prefix('') ?? [] as $name) {
                $value = $tags->get_attribute($name);
                if (!\is_string($value) || \in_array($name, self::WORDS, true) || ($name === 'href' && \in_array($tags->get_tag(), ['A', 'AREA'], true))) {
                    continue;
                }
                array_push($found, ...match ($name) {
                    'style' => self::inStyle($value),
                    // "a.jpg 1x, b.jpg 2x": each up to its first space.
                    'srcset' => array_map(static fn(string $one): string => explode(' ', trim($one))[0], explode(',', $value)),
                    default => [$value],
                });
            }
        }

        return $found;
    }

    /** @return list<string> */
    private static function inStyle(string $style): array
    {
        preg_match_all('/url\(([^)]*)\)?/i', $style, $found);

        return array_map(static fn(string $address): string => trim($address, " \t\n\r\0\x0B\"'"), $found[1]);
    }
}
