<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

/**
 * Whether an SVG only draws: the shapes, paints and texts of a picture, and nothing that runs or loads. An SVG
 * opened at its own address (a link, a frame) is a document of the site, and a script in it would run as the
 * site's own; an extension that may not serve scripts (`assets: scripts`) serves only an SVG that is one of
 * these. An element not known to draw refuses the file; an attribute not known to draw, or a reference to anything
 * but a part of the picture itself, is left out of what is served.
 *
 * What is served is what was checked (clean()): the picture as it was read, written anew in UTF-8. A file read
 * one way here and another way by a browser (UTF-7, which the parser decodes and a browser does not: `+ADw-` is
 * "<" to one and text to the other) would hide a script from the check (PLAN 961).
 */
final class PlainSvg
{
    /** A picture's elements: shapes, paints, texts and filters. */
    public const array ELEMENTS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline',
        'polygon', 'text', 'tspan', 'textpath', 'lineargradient', 'radialgradient', 'stop', 'clippath', 'mask',
        'pattern', 'marker', 'filter', 'feblend', 'fecolormatrix', 'fecomponenttransfer', 'fecomposite',
        'feconvolvematrix', 'fediffuselighting', 'fedisplacementmap', 'fedistantlight', 'fedropshadow', 'feflood',
        'fefunca', 'fefuncb', 'fefuncg', 'fefuncr', 'fegaussianblur', 'femerge', 'femergenode', 'femorphology',
        'feoffset', 'fepointlight', 'fespecularlighting', 'fespotlight', 'fetile', 'feturbulence',
    ];

    /** A picture's attributes: its shapes, paints, texts and filters. */
    private const array ATTRIBUTES = [
        'id', 'class', 'style', 'role', 'version', 'xml:space', 'xmlns', 'xmlns:xlink', 'viewbox', 'width', 'height', 'x', 'y', 'x1', 'y1',
        'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'd', 'points', 'fill', 'fill-opacity', 'fill-rule', 'stroke',
        'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset',
        'stroke-opacity', 'stroke-miterlimit', 'opacity', 'transform', 'preserveaspectratio', 'clip-path',
        'clip-rule', 'clippathunits', 'mask', 'maskunits', 'maskcontentunits', 'filter', 'filterunits',
        'primitiveunits', 'gradientunits', 'gradienttransform', 'spreadmethod', 'offset', 'stop-color',
        'stop-opacity', 'fx', 'fy', 'fr', 'patternunits', 'patterncontentunits', 'patterntransform', 'marker-start',
        'marker-mid', 'marker-end', 'markerwidth', 'markerheight', 'markerunits', 'refx', 'refy', 'orient', 'href',
        'xlink:href', 'font-family', 'font-size', 'font-weight', 'font-style', 'text-anchor', 'dominant-baseline',
        'alignment-baseline', 'letter-spacing', 'word-spacing', 'text-decoration', 'dx', 'dy', 'rotate',
        'textlength', 'lengthadjust', 'startoffset', 'method', 'spacing', 'pathlength', 'visibility', 'display',
        'color', 'vector-effect', 'shape-rendering', 'paint-order', 'focusable', 'in', 'in2', 'result',
        'stddeviation', 'mode', 'type', 'values', 'operator', 'k1', 'k2', 'k3', 'k4', 'flood-color', 'flood-opacity',
        'lighting-color', 'surfacescale', 'diffuseconstant', 'specularconstant', 'specularexponent', 'kernelmatrix',
        'order', 'divisor', 'bias', 'targetx', 'targety', 'edgemode', 'preservealpha', 'scale', 'xchannelselector',
        'ychannelselector', 'basefrequency', 'numoctaves', 'seed', 'stitchtiles', 'radius', 'azimuth', 'elevation',
        'pointsatx', 'pointsaty', 'pointsatz', 'limitingconeangle', 'z', 'tablevalues', 'slope', 'intercept',
        'amplitude', 'exponent',
    ];

    public static function is(string $content): bool
    {
        return self::clean($content) !== null;
    }

    /** The picture written anew from what was checked; null when an element does more than draw, or it is not UTF-8. */
    public static function clean(string $content): ?string
    {
        // No document type: it is where entities are declared, and they would be read before anything is checked.
        if ($content === '' || !mb_check_encoding($content, 'UTF-8') || stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false || stripos($content, '<?xml-stylesheet') !== false) {
            return null;
        }
        // Read as UTF-8 only: a declaration naming any other encoding is refused, not followed.
        if (preg_match('/^\s*<\?xml\b[^>]*\bencoding\s*=\s*["\']([^"\']*)/i', $content, $declared) === 1 && strtolower($declared[1]) !== 'utf-8') {
            return null;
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
        if (!$read || $root === null || strtolower($root->localName ?? '') !== 'svg' || !self::draws($root)) {
            return null;
        }
        $written = $document->saveXML($root);

        return \is_string($written) ? $written : null;
    }

    /** Whether a picture may carry an attribute of this name. */
    public static function attribute(string $name): bool
    {
        $name = strtolower($name);

        return \in_array($name, self::ATTRIBUTES, true) || str_starts_with($name, 'aria-');
    }

    /** Whether every url(…) in a value is to a part of the picture (#id), with CSS's escapes read: it loads nothing. */
    public static function paintsLocally(string $value): bool
    {
        // CSS reads an escape (\75 for "u") as the letter: what is checked is the value with its escapes read.
        $read = (string) preg_replace_callback('/\\\\([0-9a-fA-F]{1,6})\s?/', static function (array $m): string {
            $letter = mb_chr((int) hexdec($m[1]));

            return $letter === false ? '' : $letter;
        }, $value);
        $read = strtolower((string) preg_replace('/\\\\(.)/s', '$1', $read));
        if (preg_match_all('/url\s*\(\s*["\']?([^"\')]*)/', $read, $matches) === false) {
            return false;
        }
        foreach ($matches[1] as $target) {
            if (!str_starts_with(trim($target), '#')) {
                return false;
            }
        }

        return true;
    }

    private static function draws(\DOMElement $element): bool
    {
        if (!\in_array(strtolower($element->localName ?? ''), self::ELEMENTS, true)) {
            return false;
        }
        // An attribute not known to draw, or one that points elsewhere, is left out of what is served.
        $out = [];
        foreach ($element->attributes ?? [] as $attribute) {
            $prefix = $attribute->prefix ?? '';
            $name = strtolower(($prefix !== '' ? $prefix . ':' : '') . ($attribute->localName ?? ''));
            $value = trim($attribute->nodeValue ?? '');
            // A reference is to a part of this picture (#id), in href or in a paint (url(#id)): never an address.
            if (!self::attribute($name) || (($name === 'href' || $name === 'xlink:href') && !str_starts_with($value, '#')) || !self::paintsLocally($value)) {
                $out[] = $attribute;
            }
        }
        foreach ($out as $attribute) {
            $element->removeAttributeNode($attribute);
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
