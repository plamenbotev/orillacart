<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\PlainStyle;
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

    /** What a field may be: not a button that sends or empties the form around it, which is the shop's. */
    private const array FIELDS = [
        'text', 'search', 'email', 'url', 'tel', 'password', 'number', 'range', 'color', 'date', 'datetime-local', 'month',
        'week', 'time', 'checkbox', 'radio', 'file', 'hidden', 'button',
    ];

    /** What `target` may say: never a frame or window of the shop's by name. */
    private const array TARGETS = ['_blank', '_self'];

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
            return PlainSvg::holds($name, $text);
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
            return self::ownName($text, $extension);
        }
        if ($tag === 'label' && $name === 'for') {
            // Another's field would be ticked by a click on the extension's words: the shop's terms, in its checkout.
            return self::ownName($text, $extension);
        }
        if ($name === 'type' && $tag === 'button') {
            // The only kind there is: ScriptFreeHtml writes it on every button.
            return strtolower(trim($text)) === 'button';
        }
        if ($name === 'type' && $tag === 'input') {
            return \in_array(strtolower(trim($text)), self::FIELDS, true);
        }
        if ($name === 'target') {
            return \in_array(strtolower(trim($text)), self::TARGETS, true);
        }
        if ($name === 'srcset') {
            return self::pictures($text, $tag, $within) !== null;
        }
        if (\in_array($name, self::ADDRESSES, true)) {
            // What is cited or named (`cite`, `itemtype`) is followed by no browser.
            return self::address($text, $tag, \in_array($name, self::FOLLOWED, true) ? $within : null);
        }

        return true;
    }

    /**
     * The value of an attribute that attribute() lets stay, as it is printed: a style and a srcset hold several things
     * and are written anew from those that were checked; '' when nothing of a style stays.
     */
    public static function written(string $tag, string $name, string $value, bool $picture, ?Addresses $within = null): string
    {
        return match (strtolower($name)) {
            'style' => PlainStyle::of($value, $picture),
            'srcset' => self::pictures($value, $tag, $within) ?? '',
            default => $value,
        };
    }

    /**
     * The pictures of a srcset, read as a browser reads them (an address without spaces, then its width or density) and
     * written anew; null when one of them is not an address allowed, or there is none.
     */
    private static function pictures(string $srcset, string $tag, ?Addresses $within): ?string
    {
        $rest = trim($srcset, " \t\n\r\f,");
        $written = [];
        while ($rest !== '') {
            if (preg_match('~^([^ \t\n\r\f]*[^ \t\n\r\f,])(?:[ \t\n\r\f]+(\d+w|\d*\.?\d+x))?[ \t\n\r\f]*(?:,|\z)~', $rest, $one) !== 1 || !self::address($one[1], $tag, $within)) {
                return null;
            }
            $written[] = $one[1] . (($one[2] ?? '') === '' ? '' : ' ' . $one[2]);
            $rest = ltrim(substr($rest, \strlen($one[0])), " \t\n\r\f,");
        }

        return $written === [] ? null : implode(', ', $written);
    }

    /** Whether a name is the extension's own: `x-<id>` or `x-<id>-…`. */
    private static function ownName(string $name, ?string $extension): bool
    {
        return $extension !== null && ($name === 'x-' . $extension || str_starts_with($name, 'x-' . $extension . '-'));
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

        return $name === $prefix || (str_starts_with($name, $prefix . '-') && preg_match('/^[a-z0-9_-]+$/D', $name) === 1);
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
