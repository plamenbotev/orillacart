<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

/** What a `style` may set in what an extension shows: an allow-list of properties and functions, for HTML and for an SVG. */
final class PlainStyle
{
    /**
     * CSS properties a `style` attribute may set: how its own element looks and lays out, never where it stands
     * on the page (no `position`, offsets, `z-index`, `transform` or negative margin: a box over the checkout's
     * fields is a fake form) and nothing that loads (no url()). Custom properties (`--accent`) too.
     */
    private const array PROPERTIES = [
        'color', 'background', 'background-color', 'background-image', 'opacity', 'font', 'font-family', 'font-size',
        'font-style', 'font-weight', 'font-variant', 'line-height', 'letter-spacing', 'word-spacing', 'text-align',
        'text-decoration', 'text-decoration-color', 'text-transform', 'text-indent', 'text-shadow', 'text-overflow',
        'white-space', 'word-break', 'overflow-wrap', 'hyphens', 'vertical-align', 'list-style', 'list-style-type',
        'list-style-position', 'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'padding-inline', 'padding-block', 'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'margin-inline', 'margin-block', 'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'border-width', 'border-style', 'border-color', 'border-radius', 'border-collapse', 'border-spacing',
        'outline', 'box-shadow', 'box-sizing', 'width', 'height', 'min-width', 'min-height', 'max-width',
        'max-height', 'aspect-ratio', 'display', 'visibility', 'overflow', 'overflow-x', 'overflow-y', 'flex',
        'flex-direction', 'flex-wrap', 'flex-flow', 'flex-grow', 'flex-shrink', 'flex-basis', 'align-items',
        'align-self', 'align-content', 'justify-content', 'justify-items', 'justify-self', 'place-items',
        'place-content', 'gap', 'row-gap', 'column-gap', 'order', 'grid-template-columns', 'grid-template-rows',
        'grid-column', 'grid-row', 'grid-auto-flow', 'grid-auto-columns', 'grid-auto-rows', 'columns',
        'column-count', 'column-width', 'float', 'clear', 'cursor', 'table-layout', 'caption-side', 'object-fit',
        'object-position', 'accent-color', 'fill', 'fill-opacity', 'stroke', 'stroke-width', 'stroke-opacity',
        'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray',
    ];

    /** CSS functions a value may call: colours, sizes, gradients. Not url(), image(), attr() or anything that loads. */
    public const array FUNCTIONS = [
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color-mix', 'var', 'calc', 'min', 'max',
        'clamp', 'minmax', 'repeat', 'fit-content', 'linear-gradient', 'radial-gradient', 'conic-gradient',
        'repeating-linear-gradient', 'repeating-radial-gradient',
    ];

    /** Properties a part of a picture may set besides: how it is painted. */
    private const array PAINTS = [
        'fill-rule', 'clip-rule', 'clip-path', 'mask', 'filter', 'paint-order', 'stroke-dashoffset', 'stroke-miterlimit',
        'stop-color', 'stop-opacity', 'flood-color', 'flood-opacity', 'lighting-color', 'marker', 'marker-start',
        'marker-mid', 'marker-end', 'text-anchor', 'dominant-baseline', 'alignment-baseline', 'shape-rendering',
        'color-interpolation', 'color-interpolation-filters', 'vector-effect',
    ];

    /**
     * A `style` attribute with only the declarations PROPERTIES and FUNCTIONS allow, written anew; '' when none
     * stays. A value is letters, digits, spaces and `#%.,()+-/'"!*_`: no escape, no semicolon or brace inside it.
     * `$picture`: of a part of an SVG, which may also set PAINTS and paint with another part of it (`url(#id)`).
     */
    public static function of(string $css, bool $picture = false): string
    {
        return implode('; ', self::read($css, $picture)[0]);
    }

    /** @return list<string> the declarations of() leaves out */
    public static function leftOut(string $css, bool $picture = false): array
    {
        return self::read($css, $picture)[1];
    }

    /** @return array{list<string>, list<string>} the declarations that stay, written anew, and those that do not */
    private static function read(string $css, bool $picture): array
    {
        $kept = $leftOut = [];
        foreach (self::declarations($css) as $declaration) {
            $leftOut[$declaration] = $declaration;
            $colon = strpos($declaration, ':');
            if ($colon === false) {
                continue;
            }
            $property = strtolower(trim(substr($declaration, 0, $colon)));
            $value = trim(substr($declaration, $colon + 1));
            if (preg_match('~^[a-zA-Z0-9#%.,()\s+\-/\'"!*_]+\z~', $value) !== 1 || !self::callsOnly($value, self::FUNCTIONS, $picture)) {
                continue;
            }
            $custom = preg_match('/^--[a-z0-9-]+\z/', $property) === 1;
            if (!$custom && !\in_array($property, self::PROPERTIES, true) && !($picture && \in_array($property, self::PAINTS, true))) {
                continue;
            }
            // A margin moves the box only outward from where it stands: a negative one would lay it over what
            // the page shows before it.
            if (str_starts_with($property, 'margin') && preg_match('/^(?:auto|0|[0-9.]+(?:px|em|rem|%|ch|vw|vh)?)(?:\s+(?:auto|0|[0-9.]+(?:px|em|rem|%|ch|vw|vh)?))*(?:\s*!important)?\z/i', $value) !== 1) {
                continue;
            }
            $kept[] = $property . ': ' . $value;
            unset($leftOut[$declaration]);
        }

        return [$kept, array_values($leftOut)];
    }

    /**
     * The declarations of a style, split at the semicolons outside quotes and brackets.
     *
     * @return list<string>
     */
    private static function declarations(string $css): array
    {
        $out = [];
        $current = '';
        $quote = null;
        $depth = 0;
        foreach (mb_str_split($css) as $c) {
            if ($quote !== null) {
                $quote = $c === $quote ? null : $quote;
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(') {
                ++$depth;
            } elseif ($c === ')') {
                $depth = max(0, $depth - 1);
            } elseif ($c === ';' && $depth === 0) {
                $out[] = $current;
                $current = '';
                continue;
            }
            $current .= $c;
        }
        $out[] = $current;

        return array_values(array_filter(array_map('trim', $out), static fn(string $d): bool => $d !== ''));
    }

    /**
     * Whether a value calls only these functions, and `url()` only for another part of the same picture (`#id`): named
     * one by one, since CSS has more than url() that loads (image-set(), src(), cross-fade()) and gets new ones.
     *
     * @param list<string> $functions
     */
    public static function callsOnly(string $value, array $functions, bool $picture): bool
    {
        if ($picture) {
            $value = (string) preg_replace('~url\(\s*(["\']?)#[^\s"\'()\\\\]+\1\s*\)~i', ' ', $value);
        }
        if (preg_match_all('~([^\s(),"\'/*+]*)\s*\(~', $value, $calls) === false) {
            return false;
        }

        return array_all($calls[1], static fn(string $function): bool => $function === '' || \in_array(strtolower($function), $functions, true));
    }
}
