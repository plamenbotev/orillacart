<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

/**
 * Whether an SVG only draws: the shapes, paints and texts of a picture, and nothing that runs or loads. An SVG
 * opened at its own address (a link, a frame) is a document of the site, and a script in it would run as the
 * site's own; an extension that may not serve scripts (`assets: scripts`) serves only an SVG that is one of
 * these. What is not known to draw is refused: an allow-list of elements, no attribute that handles an event,
 * no reference but to a part of the picture itself.
 */
final class PlainSvg
{
    private const array ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline',
        'polygon', 'text', 'tspan', 'textpath', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask',
        'pattern', 'marker', 'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite',
        'feconvolvematrix', 'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood',
        'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology',
        'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
    ];

    public static function is(string $content): bool
    {
        // No document type: it is where entities are declared, and they would be read before anything is checked.
        if ($content === '' || stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false || stripos($content, '<?xml-stylesheet') !== false) {
            return false;
        }
        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        try {
            $read = $document->loadXML($content, \LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        $root = $document->documentElement;
        if (!$read || $root === null || strtolower($root->localName ?? '') !== 'svg') {
            return false;
        }

        return self::draws($root);
    }

    private static function draws(\DOMElement $element): bool
    {
        if (!\in_array(strtolower($element->localName ?? ''), self::ELEMENTS, true)) {
            return false;
        }
        foreach ($element->attributes ?? [] as $attribute) {
            $name = strtolower($attribute->localName ?? '');
            $value = trim($attribute->nodeValue ?? '');
            if (str_starts_with($name, 'on')) {
                return false;
            }
            // A reference is to a part of this picture (#id), in href or in a paint (url(#id)): never an address.
            if ($name === 'href' && !str_starts_with($value, '#')) {
                return false;
            }
            if (preg_match('/url\s*\(\s*["\']?(?!#)/i', $value) === 1 || preg_match('/(?:javascript|data|vbscript)\s*:/i', $value) === 1 || stripos($value, '@import') !== false || stripos($value, 'expression') !== false) {
                return false;
            }
        }
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement && !self::draws($child)) {
                return false;
            }
            // Text and comments are a picture's; an instruction to whatever reads it is not.
            if ($child instanceof \DOMProcessingInstruction || $child instanceof \DOMEntityReference) {
                return false;
            }
        }

        return true;
    }
}
