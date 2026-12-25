<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Markup;

/**
 * Text and data as HTML that a page may hold. WordPress looks for shortcodes in a page after its blocks have printed,
 * in attributes too: "[gallery ids=1]" that a visitor typed in a search field, escaped or not, runs another plugin's
 * code with what they wrote. So a "[" is written here in a way a browser reads as one and WordPress does not. What
 * prints somebody's words in a block goes through this rather than esc_html() or esc_attr(). Since version 49.
 */
final class PageText
{
    /** Text, for between tags or for a quoted attribute. */
    public static function escaped(string $text): string
    {
        return self::closed(htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
    }

    /** Text that is escaped already, with its "[" as entities. Not for HTML with a script or a style in it, which read no entities. */
    public static function closed(string $escaped): string
    {
        return str_replace('[', '&#91;', $escaped);
    }

    /**
     * Data as JSON for a `<script type="application/json">`: nothing in it ends the element, starts a comment or reads
     * as a shortcode.
     *
     * @throws \JsonException for what JSON cannot say
     */
    public static function json(mixed $data): string
    {
        $json = json_encode($data, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_HEX_APOS | \JSON_PRESERVE_ZERO_FRACTION | \JSON_THROW_ON_ERROR);

        // Inside the strings (none holds a quote, which is \u0022) both are escapes; a list's own "[" is followed by a space.
        return (string) preg_replace_callback('/"[^"]*+"|\[/', static fn(array $part): string => $part[0] === '[' ? '[ ' : str_replace(['[', '-'], ['\u005b', '\u002d'], $part[0]), $json);
    }
}
