<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Shared\View\Addresses;

/**
 * What an extension's template printed, kept to what PlainHtml allows (design 73): read with WordPress's HTML
 * processor as a browser builds it, and written anew from what was read, so the browser reads exactly what was
 * checked: every text and attribute value escaped again, every element closed, nothing closed that the piece did
 * not open (a slot's `</form>` cannot end the shop's checkout form).
 *
 * Kept: the elements, attributes and addresses PlainHtml names; a `<script>` only as data (`application/json`,
 * `application/ld+json`); a block's comment (`<!-- wp:… -->`) with its attributes written anew; a
 * `style` attribute's declarations that PlainHtml allows. Taken out, with what they hold: scripts that are not
 * kept, styles (a stylesheet is a file of the package), frames, `<template>`, `<noscript>`, `<title>`,
 * MathML and `<foreignObject>`. Any other element not allowed goes and what it holds stays, cleaned.
 *
 * An element stands only where a browser leaves it: an item of a list in its list, a link, a button or a heading not
 * inside another. Elsewhere its tag closes one of the page's own around the piece, whatever box the piece is in, and
 * what follows is outside that box (PLAN 1285).
 *
 * Where the processor cannot follow a piece as a browser would (some tables with loose text, misnested formatting),
 * or the piece ends inside a tag or a comment, the whole piece is escaped: it reaches the page as text.
 */
final class ScriptFreeHtml
{
    /** Elements taken out with everything they hold: what they hold is not shown as it stands, or not as HTML. */
    private const array WHOLE = ['SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT', 'TITLE', 'IFRAME', 'NOEMBED', 'NOFRAMES', 'XMP', 'OBJECT', 'EMBED', 'APPLET', 'MATH', 'FOREIGNOBJECT', 'HEAD'];

    private const array HEADINGS = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    /**
     * The piece as it may reach the page; `$extension` is whose template printed it (its own data attributes stay).
     * A `$part` is put into other HTML and cleaned again with it: items may stand alone in it, for a list around them.
     * `$within`: what leads to or loads from another site than these goes.
     */
    public static function clean(string $html, ?string $extension = null, bool $part = false, ?Addresses $within = null): string
    {
        if ($html === '') {
            return '';
        }
        if (!class_exists(\WP_HTML_Processor::class)) {
            // Outside WordPress (a build, a unit test) nothing reaches a browser; inside it, the processor is there (6.7).
            return \defined('ABSPATH') ? self::escaped($html) : self::noTagLeftOpen($html);
        }
        $processor = \WP_HTML_Processor::create_fragment($html);
        if ($processor === null) {
            return self::escaped($html);
        }
        $out = '';
        $skipping = null;
        $open = [];
        while ($processor->next_token()) {
            $type = $processor->get_token_type();
            if ($skipping !== null) {
                // Inside an element taken out whole, until its end (the depth it stood at, once it is closed).
                if ($type === '#tag' && $processor->is_tag_closer() && $processor->get_current_depth() < $skipping) {
                    $skipping = null;
                }
                continue;
            }
            $out .= match ($type) {
                '#text' => self::text($processor->get_modifiable_text()),
                '#comment' => self::blockComment($processor->get_modifiable_text()),
                '#tag' => self::tag($processor, $extension, $part, $within, $open, $skipping),
                default => '',
            };
        }
        if ($processor->get_last_error() !== null || $processor->paused_at_incomplete_token()) {
            return self::escaped($html);
        }

        return $out . self::closed($open, 0);
    }

    /**
     * The end tags of what was printed deeper than what is open now. The processor may take an element off without
     * telling of its end (a link, once another begins): it is closed with what is around it.
     *
     * @param list<array{string, int}> $open
     */
    private static function closed(array &$open, int $depth): string
    {
        $ends = '';
        while ($open !== [] && $open[\count($open) - 1][1] > $depth) {
            $ends .= '</' . array_pop($open)[0] . '>';
        }

        return $ends;
    }

    /**
     * Whether a browser would read the element elsewhere than where it stands, closing what is around it.
     *
     * @param list<string> $open the elements printed around it, innermost last
     */
    private static function misplaced(string $name, array $open, bool $part): bool
    {
        $parent = $open[\count($open) - 1] ?? null;
        if ($part && $parent === null) {
            return false;
        }

        return match (true) {
            // Browsers differ on what else a list of choices may hold; the older ones close it there.
            \in_array('select', $open, true) => !\in_array($name, ['option', 'optgroup', 'hr'], true),
            $name === 'li' => !\in_array($parent, ['ul', 'ol', 'menu'], true),
            $name === 'dt', $name === 'dd' => $parent !== 'dl' && !($parent === 'div' && ($open[\count($open) - 2] ?? null) === 'dl'),
            \in_array($name, self::HEADINGS, true) => array_intersect($open, self::HEADINGS) !== [],
            $name === 'a', $name === 'button' => \in_array($name, $open, true),
            default => false,
        };
    }

    /**
     * A tag as it may be printed, or nothing; `$skipping` is set when the element goes with what it holds.
     *
     * @param list<array{string, int}> $open the elements printed and not closed yet, innermost last, with their depth
     */
    private static function tag(\WP_HTML_Processor $processor, ?string $extension, bool $part, ?Addresses $within, array &$open, ?int &$skipping): string
    {
        $tag = (string) $processor->get_tag();
        $picture = $processor->get_namespace() === 'svg';
        $html = $processor->get_namespace() === 'html';
        $name = $html ? strtolower($tag) : (string) $processor->get_qualified_tag_name();
        if ($processor->is_tag_closer()) {
            return self::closed($open, $processor->get_current_depth());
        }
        $kept = ($html || $picture) && PlainHtml::element($tag, $picture) && ($tag !== 'SCRIPT' || !$html || self::data($processor));
        if ($kept && $html && $tag === 'SCRIPT' && str_contains($processor->get_modifiable_text(), '<')) {
            // Data holding "<": inside a picture or a formula a browser reads tags there.
            $kept = false;
        }
        if (!$kept) {
            if (\in_array($tag, self::WHOLE, true) && $processor->expects_closer() === true) {
                $skipping = $processor->get_current_depth();
            }

            return '';
        }
        if ($html && self::misplaced($name, array_column($open, 0), $part)) {
            return '';
        }
        if ($processor->expects_closer() === true) {
            $open[] = [$name, $processor->get_current_depth()];
        }
        $out = '<' . $name;
        foreach ($processor->get_attribute_names_with_prefix('') ?? [] as $attribute) {
            if (!\is_string($attribute)) {
                continue;
            }
            $value = $processor->get_attribute($attribute);
            if ($value === null || !PlainHtml::attribute($tag, $attribute, $value, $picture, $extension, $within)) {
                continue;
            }
            if ($attribute === 'style' && \is_string($value)) {
                $value = PlainHtml::style($value);
                if ($value === '') {
                    continue;
                }
            }
            // A picture's xlink:href is named "xlink href" by the processor, as the DOM keeps it.
            $out .= ' ' . ($html ? $attribute : str_replace(' ', ':', (string) $processor->get_qualified_attribute_name($attribute)));
            if (\is_string($value)) {
                $out .= '="' . self::text($value) . '"';
            }
        }
        if (!$html && $processor->has_self_closing_flag()) {
            return $out . ' />';
        }
        $out .= '>';
        if ($html && $tag === 'SCRIPT') {
            // Data, written anew as JSON in which no "[" reads as a shortcode; what is not JSON goes.
            $data = self::dataText($processor->get_modifiable_text());

            return $data === null ? '' : $out . $data . '</script>';
        }
        if ($html && $tag === 'TEXTAREA') {
            // A newline right after the tag is dropped by the browser: one is written, so the text's own stays.
            return $out . "\n" . self::text($processor->get_modifiable_text()) . '</textarea>';
        }
        if ($html && ($tag === 'PRE' || $tag === 'LISTING')) {
            return $out . "\n";
        }

        return $out;
    }

    /**
     * Text or an attribute's value, escaped, with every "[" as an entity: a page's content is searched for
     * shortcodes after its blocks have printed, and "[contact-form to=…]" in an extension's output would run
     * another plugin's code with what the extension wrote. A browser shows the same.
     */
    private static function text(string $text): string
    {
        return str_replace('[', '&#91;', htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'));
    }

    /**
     * A block's comment in a pattern (`<!-- wp:name {attributes} /-->`), written anew: the name as blocks are
     * named, the attributes as JSON with nothing in them that ends the comment, makes a tag or reads as a
     * shortcode. Any other comment is left out.
     */
    private static function blockComment(string $comment): string
    {
        if (preg_match('~^\s*(/)?wp:([a-z][a-z0-9_-]*(?:/[a-z][a-z0-9_-]*)?)\s+(?:(\{.*\})\s+)?(/)?\s*$~s', $comment, $m) !== 1) {
            return '';
        }
        $attributes = '';
        if (($m[3] ?? '') !== '') {
            if ($m[1] !== '') {
                return '';
            }
            $decoded = json_decode($m[3], false, 64);
            if (!$decoded instanceof \stdClass) {
                return '';
            }
            $attributes = self::json((string) json_encode($decoded, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_HEX_APOS)) . ' ';
        }

        return '<!-- ' . $m[1] . 'wp:' . $m[2] . ' ' . $attributes . (($m[4] ?? '') !== '' ? '/' : '') . '-->';
    }

    /** JSON with "[" and "-" inside its strings as escapes, and a space after each "[" of an array: no shortcode, no "--". */
    private static function json(string $json): string
    {
        $out = '';
        $inString = false;
        for ($i = 0, $n = \strlen($json); $i < $n; ++$i) {
            $c = $json[$i];
            if ($inString && $c === '\\') {
                $out .= $c . $json[++$i];
                continue;
            }
            if ($c === '"') {
                $inString = !$inString;
            }
            $out .= match (true) {
                $inString && $c === '[' => '\\u005b',
                $inString && $c === '-' => '\\u002d',
                !$inString && $c === '[' => '[ ',
                default => $c,
            };
        }

        return $out;
    }

    /** A data script's JSON written anew, with no "[" or "-" left to read as a shortcode or a comment's end; null when it is not JSON. */
    private static function dataText(string $text): ?string
    {
        try {
            $decoded = json_decode(trim($text), false, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return self::json((string) json_encode($decoded, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_QUOT | \JSON_HEX_APOS | \JSON_PRESERVE_ZERO_FRACTION));
    }

    /** Whether the script is data a browser never runs. */
    private static function data(\WP_HTML_Processor $processor): bool
    {
        $kind = $processor->get_attribute('type');

        return \is_string($kind) && \in_array(strtolower(trim($kind)), PlainHtml::DATA, true) && $processor->get_attribute('src') === null;
    }

    /**
     * The piece with no `<` left open at its end. Each template, block and slot is cleaned by itself and printed
     * next to the others: a piece ending in "see <" is text here, and the start of a tag once the next piece
     * (`img src=x onerror=…>`) follows it. What comes after the last `>` is text, so a `<` there is written as one.
     */
    private static function noTagLeftOpen(string $html): string
    {
        $end = strrpos($html, '>');
        $tail = $end === false ? $html : substr($html, $end + 1);

        return str_contains($tail, '<') ? substr($html, 0, \strlen($html) - \strlen($tail)) . str_replace('<', '&lt;', $tail) : $html;
    }

    private static function escaped(string $html): string
    {
        return self::text($html);
    }
}
