<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\PlainSvg;

/**
 * What an extension's HTML may hold (design 73): the elements, attributes and addresses known to show something
 * and nothing more. Anything not named here is taken out, however harmless it looks: a list of what is
 * dangerous always misses something a browser, a theme's script or a later standard reads as an instruction
 * (`data-wp-*`, `formaction`, `ping`), and one known to be plain does not.
 *
 * Not here, and so taken out: `<style>` (a stylesheet is a file of the package, `assets: serve`), frames, objects and embeds, forms and what joins a field to one (`form`,
 * `formaction`), `<base>`, `<meta>`, `<link>`, `<noscript>`, `<template>`, `<dialog>`, MathML, every `on…`
 * handler, `popover`, `ping`, `srcdoc`, and data attributes but the extension's own (`data-x-<id>…`), which no
 * script but its own reads. Ids and field names are the extension's own too (`x-<id>-…`): another's id stands in
 * for what a script looks up by it, and a field inside the shop's checkout form is sent with it.
 */
final class PlainHtml
{
    /** HTML's elements that show text, media, lists, tables and fields. */
    private const array ELEMENTS = [
        'a', 'abbr', 'address', 'article', 'aside', 'audio', 'b', 'bdi', 'bdo', 'blockquote', 'br', 'button',
        'caption', 'cite', 'code', 'col', 'colgroup', 'data', 'datalist', 'dd', 'del', 'details', 'dfn', 'div', 'dl',
        'dt', 'em', 'fieldset', 'figcaption', 'figure', 'footer', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'header',
        'hgroup', 'hr', 'i', 'img', 'input', 'ins', 'kbd', 'label', 'legend', 'li', 'main', 'mark', 'menu', 'meter',
        'nav', 'ol', 'optgroup', 'option', 'output', 'p', 'picture', 'pre', 'progress', 'q', 'rp', 'rt', 'ruby', 's',
        'samp', 'search', 'section', 'select', 'small', 'source', 'span', 'strong', 'sub', 'summary', 'sup', 'table',
        'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'time', 'tr', 'track', 'u', 'ul', 'var', 'video', 'wbr',
        'script', 'svg',
    ];

    /** Attributes every element may have. */
    private const array GLOBAL = [
        'id', 'class', 'title', 'lang', 'dir', 'hidden', 'role', 'tabindex', 'translate', 'style', 'itemscope',
        'itemprop', 'itemtype', 'itemid', 'itemref',
    ];

    /** Attributes of one element. */
    private const array OWN = [
        'a' => ['href', 'target', 'rel', 'hreflang', 'type', 'download'],
        'img' => ['src', 'srcset', 'sizes', 'alt', 'width', 'height', 'loading', 'decoding'],
        'source' => ['src', 'srcset', 'sizes', 'type', 'media', 'width', 'height'],
        'video' => ['src', 'poster', 'controls', 'autoplay', 'muted', 'loop', 'playsinline', 'preload', 'width', 'height'],
        'audio' => ['src', 'controls', 'autoplay', 'muted', 'loop', 'preload'],
        'track' => ['src', 'kind', 'srclang', 'label', 'default'],
        'input' => ['type', 'name', 'value', 'placeholder', 'checked', 'disabled', 'readonly', 'required', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'size', 'multiple', 'autocomplete', 'inputmode', 'list', 'accept'],
        'button' => ['type', 'name', 'value', 'disabled'],
        'select' => ['name', 'multiple', 'disabled', 'required', 'size', 'autocomplete'],
        'option' => ['value', 'selected', 'disabled', 'label'],
        'optgroup' => ['label', 'disabled'],
        'textarea' => ['name', 'rows', 'cols', 'placeholder', 'disabled', 'readonly', 'required', 'maxlength', 'minlength', 'wrap', 'autocomplete'],
        'label' => ['for'],
        'fieldset' => ['disabled', 'name'],
        'output' => ['for', 'name'],
        'meter' => ['value', 'min', 'max', 'low', 'high', 'optimum'],
        'progress' => ['value', 'max'],
        'details' => ['open', 'name'],
        'ol' => ['start', 'reversed', 'type'],
        'li' => ['value'],
        'td' => ['colspan', 'rowspan', 'headers'],
        'th' => ['colspan', 'rowspan', 'headers', 'scope', 'abbr'],
        'col' => ['span'],
        'colgroup' => ['span'],
        'time' => ['datetime'],
        'data' => ['value'],
        'del' => ['cite', 'datetime'],
        'ins' => ['cite', 'datetime'],
        'blockquote' => ['cite'],
        'q' => ['cite'],
        'script' => ['type'],
    ];

    /** Attributes that hold an address. */
    private const array ADDRESSES = ['href', 'src', 'poster', 'cite', 'itemtype', 'itemid'];

    /** Those of them a browser loads, or goes to at a click. */
    private const array FOLLOWED = ['href', 'src', 'poster'];

    /** What `target` may say: never a frame or window of the shop's by name. */
    private const array TARGETS = ['_blank', '_self'];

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
    private const array FUNCTIONS = [
        'rgb', 'rgba', 'hsl', 'hsla', 'hwb', 'lab', 'lch', 'oklab', 'oklch', 'color-mix', 'var', 'calc', 'min', 'max',
        'clamp', 'minmax', 'repeat', 'fit-content', 'linear-gradient', 'radial-gradient', 'conic-gradient',
        'repeating-linear-gradient', 'repeating-radial-gradient',
    ];

    /** Script types a browser keeps as data and never runs. */
    public const array DATA = ['application/json', 'application/ld+json'];

    /** Whether the element may be printed; `$picture` when it stands inside an `<svg>`. */
    public static function element(string $tag, bool $picture): bool
    {
        return \in_array(strtolower($tag), $picture ? PlainSvg::ELEMENTS : self::ELEMENTS, true);
    }

    /**
     * Whether the attribute may stay on the element, with its value as the browser reads it (entities decoded;
     * true for one with no value). `$extension` is whose template it is: its own data attributes stay. `$within`: the
     * sites it may lead to and load from; without it, any.
     */
    public static function attribute(string $tag, string $name, string|bool $value, bool $picture, ?string $extension, ?Addresses $within = null): bool
    {
        $tag = strtolower($tag);
        $name = strtolower($name);
        $text = \is_string($value) ? $value : '';
        if ($picture) {
            if (!PlainSvg::attribute($name)) {
                return false;
            }
            // A reference is to a part of this picture (#id), in href or in a paint (url(#id)): never an address.
            if ($name === 'href' || $name === 'xlink:href') {
                return str_starts_with(trim($text), '#');
            }

            // A style is CSS, whose rules are PLAN 964's; a paint in an attribute is a colour or url(#id).
            return $name === 'style' || PlainSvg::paintsLocally($text);
        }
        if (!self::named($tag, $name, $extension)) {
            return false;
        }
        if ($tag === 'script') {
            // A data script is found by its type or the extension's own data attribute: an id or a class would let
            // it stand in for another's (WordPress finds its emoji settings as script#wp-emoji-settings, the first
            // on the page).
            return $name === 'type' || self::ownData($name, $extension);
        }
        if ($name === 'id' || $name === 'name') {
            // A page's ids and a form's field names are read by the shop's and WordPress's scripts, and a field
            // inside the shop's form is sent with it (a slot's hidden `email` in the checkout): the extension's
            // are its own, `x-<id>-…`.
            return $extension !== null && ($text === 'x-' . $extension || str_starts_with($text, 'x-' . $extension . '-'));
        }
        if ($name === 'target') {
            return \in_array(strtolower(trim($text)), self::TARGETS, true);
        }
        if ($name === 'srcset') {
            foreach (explode(',', $text) as $candidate) {
                if (!self::address(preg_split('/\s+/', trim($candidate))[0] ?? '', $tag, $within)) {
                    return false;
                }
            }

            return true;
        }
        if (\in_array($name, self::ADDRESSES, true)) {
            // What is cited or named (`cite`, `itemtype`) is followed by no browser.
            return self::address($text, $tag, \in_array($name, self::FOLLOWED, true) ? $within : null);
        }

        return true;
    }

    /**
     * A `style` attribute with only the declarations PROPERTIES and FUNCTIONS allow, written anew; '' when none
     * stays. A value is letters, digits, spaces and `#%.,()+-/'"!*`: no escape, no semicolon or brace inside it.
     */
    public static function style(string $css): string
    {
        $kept = [];
        foreach (self::declarations($css) as $declaration) {
            $colon = strpos($declaration, ':');
            if ($colon === false) {
                continue;
            }
            $property = strtolower(trim(substr($declaration, 0, $colon)));
            $value = trim(substr($declaration, $colon + 1));
            if ($value === '' || preg_match('~^[a-zA-Z0-9#%.,()\s+\-/\'"!*]+$~', $value) !== 1) {
                continue;
            }
            $custom = preg_match('/^--[a-z0-9-]+$/', $property) === 1;
            if (!$custom && !\in_array($property, self::PROPERTIES, true)) {
                continue;
            }
            preg_match_all('/([a-zA-Z-]+)\s*\(/', $value, $calls);
            foreach ($calls[1] as $function) {
                if (!\in_array(strtolower($function), self::FUNCTIONS, true)) {
                    continue 2;
                }
            }
            // A margin moves the box only outward from where it stands: a negative one would lay it over what
            // the page shows before it.
            if (str_starts_with($property, 'margin') && preg_match('/^(?:auto|0|[0-9.]+(?:px|em|rem|%|ch|vw|vh)?)(?:\s+(?:auto|0|[0-9.]+(?:px|em|rem|%|ch|vw|vh)?))*(?:\s*!important)?$/i', $value) !== 1) {
                continue;
            }
            $kept[] = $property . ': ' . $value;
        }

        return implode('; ', $kept);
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

    /** Whether an attribute of this name may stand on the element at all, whatever its value (the template check). */
    public static function named(string $tag, string $name, ?string $extension): bool
    {
        $tag = strtolower($tag);
        $name = strtolower($name);

        return \in_array($name, self::GLOBAL, true) || \in_array($name, self::OWN[$tag] ?? [], true) || str_starts_with($name, 'aria-') || self::ownData($name, $extension);
    }

    /** What an extension's own data attributes begin with: `data-x-<id>`, a name no other script reads. */
    public static function dataPrefix(string $extension): string
    {
        return 'data-x-' . $extension;
    }

    private static function ownData(string $name, ?string $extension): bool
    {
        if ($extension === null) {
            return false;
        }
        $prefix = self::dataPrefix($extension);

        return $name === $prefix || (str_starts_with($name, $prefix . '-') && preg_match('/^[a-z0-9_-]+$/', $name) === 1);
    }

    /**
     * Whether an address is one of the site's (a path, a query, a fragment) or a web, mail or telephone address;
     * a picture (`<img>`, `<source>`) may also be given as a `data:image/…`. `$within`: one of the web is of these sites.
     */
    public static function address(string $value, string $tag, ?Addresses $within = null): bool
    {
        // As a browser reads it: no spaces or control characters, in any case.
        $address = strtolower((string) preg_replace('/[\x00-\x20\x7F]+/', '', $value));
        if (preg_match('~^[a-z][a-z0-9+.-]*:~', $address, $scheme) !== 1) {
            // No scheme: a path, a query, a fragment or another host's address without one (//host/…).
            return $within === null || $within->allows($value);
        }

        return \in_array($scheme[0], ['mailto:', 'tel:'], true)
            || (\in_array($scheme[0], ['http:', 'https:'], true) && ($within === null || $within->allows($value)))
            || (\in_array($tag, ['img', 'source'], true) && preg_match('~^data:image/(?:png|gif|jpeg|webp|avif)[;,]~', $address) === 1);
    }

}
