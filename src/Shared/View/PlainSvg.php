<?php

declare(strict_types=1);

namespace OrillaCart\Shared\View;

use OrillaCart\Shared\Domain\Text;

/**
 * Whether an SVG only draws: the shapes, paints and texts of a picture, and nothing that runs or loads. An SVG
 * opened at its own address (a link, a frame) is a document of the site, and a script in it would run as the
 * site's own; an extension serves only an SVG that is one of these. An element not known to draw refuses the file; an attribute not known to draw, or a reference to anything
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

    /** What an attribute's value may call besides PlainStyle's: moves, filters and shapes. */
    private const array FUNCTIONS = [
        'matrix', 'translate', 'translatex', 'translatey', 'scale', 'scalex', 'scaley', 'rotate', 'skewx', 'skewy', 'blur',
        'brightness', 'contrast', 'drop-shadow', 'grayscale', 'hue-rotate', 'invert', 'opacity', 'saturate', 'sepia',
        'circle', 'ellipse', 'inset', 'polygon', 'path', 'rect',
    ];

    public static function is(string $content): bool
    {
        return self::clean($content) !== null;
    }

    /** The picture written anew from what was checked; null when an element does more than draw, or it is not UTF-8. */
    public static function clean(string $content): ?string
    {
        return self::read($content)[0];
    }

    /**
     * The picture as clean() gives it, and what was left out of it or why there is none.
     *
     * @return array{string|null, list<LeftOut>}
     */
    public static function read(string $content): array
    {
        // No document type: it is where entities are declared, and they would be read before anything is checked.
        if ($content === '' || !mb_check_encoding($content, 'UTF-8') || stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false || stripos($content, '<?xml-stylesheet') !== false) {
            return self::refused(1, Text::of('An SVG is text in UTF-8, without a document type or a style sheet: the picture is refused.'));
        }
        // Read as UTF-8 only: a declaration naming any other encoding is refused, not followed.
        if (preg_match('/^\s*<\?xml\b[^>]*\bencoding\s*=\s*["\']([^"\']*)/i', $content, $declared) === 1 && strtolower($declared[1]) !== 'utf-8') {
            return self::refused(1, Text::of('An SVG is text in UTF-8, without a document type or a style sheet: the picture is refused.'));
        }
        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        try {
            $read = $document->loadXML($content, \LIBXML_NONET);
            $error = libxml_get_last_error();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($before);
        }
        $root = $document->documentElement;
        if (!$read || $root === null || strtolower($root->localName ?? '') !== 'svg') {
            return self::refused($error === false ? 1 : max(1, $error->line), Text::of('It does not read as an SVG: the picture is refused.'));
        }
        $leftOut = [];
        $refused = self::notDrawing($root, $leftOut);
        if ($refused !== null) {
            return [null, [$refused]];
        }
        $written = $document->saveXML($root);

        return [\is_string($written) ? $written : null, $leftOut];
    }

    /** @return array{null, list<LeftOut>} */
    private static function refused(int $line, Text $why): array
    {
        return [null, [new LeftOut($line, $why)]];
    }

    /** Whether a picture may carry an attribute of this name. */
    public static function attribute(string $name): bool
    {
        $name = strtolower($name);

        return \in_array($name, self::ATTRIBUTES, true) || str_starts_with($name, 'aria-');
    }

    /**
     * Whether an attribute may stay with this value: a reference is to a part of the picture (#id), in href or in a paint
     * (url(#id)), and a paint calls the functions that colour and shape, never one that loads. No escape: CSS reads
     * `\75rl(` as `url(`. A style is checked where it is written anew (PlainStyle).
     */
    public static function holds(string $name, string $value): bool
    {
        $name = strtolower($name);
        if (!self::attribute($name)) {
            return false;
        }
        if ($name === 'href' || $name === 'xlink:href') {
            return str_starts_with(trim($value), '#');
        }
        if ($name === 'style' || \in_array($name, ['id', 'class', 'role'], true) || str_starts_with($name, 'aria-')) {
            // Words and names, which no one reads as CSS.
            return true;
        }

        return preg_match('/[\\\\\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) !== 1 && PlainStyle::callsOnly($value, [...PlainStyle::FUNCTIONS, ...self::FUNCTIONS], true);
    }

    /**
     * What in the element does more than draw, and refuses the picture; null when nothing does. An attribute not known to
     * draw, or one that points elsewhere, is taken off.
     *
     * @param list<LeftOut> $leftOut each attribute taken off is added
     */
    private static function notDrawing(\DOMElement $element, array &$leftOut): ?LeftOut
    {
        $tag = $element->localName ?? '';
        if (!\in_array(strtolower($tag), self::ELEMENTS, true)) {
            return new LeftOut($element->getLineNo(), Text::of('A <%s> does more than draw: the picture is refused.', $tag), strtolower($tag) === 'script');
        }
        $out = [];
        foreach ($element->attributes ?? [] as $attribute) {
            $prefix = $attribute->prefix ?? '';
            $name = strtolower(($prefix !== '' ? $prefix . ':' : '') . ($attribute->localName ?? ''));
            $value = $attribute->nodeValue ?? '';
            if ($name === 'style') {
                $style = PlainStyle::of($value, picture: true);
                foreach ($style === '' ? [] : PlainStyle::leftOut($value, picture: true) as $declaration) {
                    $leftOut[] = new LeftOut($element->getLineNo(), Text::of('The style "%s" is left out: it does not draw, or points outside the picture.', mb_strimwidth($declaration, 0, 80, '…')));
                }
                if ($style !== '') {
                    $attribute->nodeValue = $style;
                    continue;
                }
            } elseif (self::holds($name, $value)) {
                continue;
            }
            $out[] = $attribute;
            $leftOut[] = new LeftOut($element->getLineNo(), Text::of('The "%s" attribute is left out: it does not draw, or points outside the picture.', $name), str_starts_with($name, 'on'));
        }
        foreach ($out as $attribute) {
            $element->removeAttributeNode($attribute);
        }
        foreach ($element->childNodes as $child) {
            $refused = $child instanceof \DOMElement ? self::notDrawing($child, $leftOut) : null;
            // Text and comments are a picture's; an instruction to whatever reads it is not.
            if ($child instanceof \DOMProcessingInstruction || $child instanceof \DOMEntityReference) {
                $refused = new LeftOut($child->getLineNo(), Text::of('An instruction or entity in it is no drawing: the picture is refused.'));
            }
            if ($refused !== null) {
                return $refused;
            }
        }

        return null;
    }
}
