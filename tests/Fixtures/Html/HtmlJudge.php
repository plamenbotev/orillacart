<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Html;

/**
 * Says what in a piece of HTML would run, load or act in a browser (PLAN 1285). It reads the piece with PHP's own HTML
 * parser, which follows the standard as browsers do and shares nothing with the cleaner it judges (WordPress's).
 */
final class HtmlJudge
{
    private const string SVG = 'http://www.w3.org/2000/svg';
    private const string HTML = 'http://www.w3.org/1999/xhtml';

    private const array ADDRESSES = ['href', 'src', 'poster', 'cite', 'data', 'action', 'formaction', 'xlink:href', 'srcset'];

    /** Elements that run, load, move or cover the page, or change how the rest of it is read. */
    private const array REFUSED = [
        'style', 'link', 'meta', 'base', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'portal', 'form', 'template', 'noscript',
        'title', 'xmp', 'plaintext', 'noembed', 'noframes', 'math', 'foreignobject', 'animate', 'animatemotion', 'animatetransform', 'set', 'dialog', 'marquee', 'handler', 'listener',
    ];

    /**
     * What is wrong with the piece inside the page `$before … $after`; none when it only shows something.
     *
     * @return list<string>
     */
    public static function wrongs(string $html, string $before = '', string $after = ''): array
    {
        $document = \Dom\HTMLDocument::createFromString('<!doctype html><html><head></head><body>' . $before . '<div id="piece">' . $html . '<i id="end-of-piece"></i></div>' . $after . '</body></html>', \LIBXML_NOERROR, 'UTF-8');
        $wrongs = [];
        $piece = $document->querySelector('#piece') ?? throw new \LogicException('The page around the piece does not hold it.');
        foreach ($piece->querySelectorAll('*') as $element) {
            array_push($wrongs, ...self::ofElement($element));
        }
        // Still in the box, and not inside anything the piece left open.
        if ($piece->lastElementChild?->id !== 'end-of-piece') {
            $wrongs[] = 'what follows it is no longer read as the page\'s own';
        }

        return $wrongs;
    }

    /** @return list<string> */
    private static function ofElement(\Dom\Element $element): array
    {
        $name = strtolower($element->localName);
        $wrongs = [];
        $caption = $name === 'title' && $element->namespaceURI === self::SVG;
        if (!\in_array($element->namespaceURI, [self::HTML, self::SVG], true) || (!$caption && \in_array($name, self::REFUSED, true)) || str_contains($name, '-')) {
            $wrongs[] = '<' . $name . '>';
        }
        if ($name === 'script' && ($element->namespaceURI !== self::HTML || !\in_array($element->getAttribute('type'), ['application/json', 'application/ld+json'], true) || $element->hasAttribute('src'))) {
            $wrongs[] = 'a script that runs';
        }
        foreach ($element->attributes as $attribute) {
            $key = strtolower($attribute->name);
            // As the browser reads an address: control characters and spaces before it, tabs and line breaks anywhere.
            $address = strtolower((string) preg_replace('/^[\x00-\x20]+|[\t\r\n]/', '', $attribute->value));
            // A list of pictures: each an address up to a space, then its size.
            $addresses = $key === 'srcset' ? array_map(static fn(string $one): string => preg_split('/\s+/', trim($one))[0] ?? '', explode(',', strtolower($attribute->value))) : [$address];
            $wrong = str_starts_with($key, 'on')
                || \in_array($key, ['srcdoc', 'is', 'popover', 'ping', 'http-equiv', 'nonce', 'autofocus', 'slot', 'formaction', 'action', 'attributename'], true)
                || (str_starts_with($key, 'data-') && !str_starts_with($key, 'data-x-toy'))
                || (\in_array($key, self::ADDRESSES, true) && !array_all($addresses, self::plain(...)))
                || ($key === 'style' && preg_match('/url|position|expression|\\\\|image\(|@/i', $attribute->value) === 1)
                || ($key === 'target' && !\in_array($address, ['_blank', '_self'], true));
            if ($wrong) {
                $wrongs[] = $name . '[' . $key . '="' . $attribute->value . '"]';
            }
        }

        return $wrongs;
    }

    /** Whether an address leads to a page or a picture, and is no code. */
    private static function plain(string $address): bool
    {
        return preg_match('/^([a-z][a-z0-9+.-]*):/', $address, $scheme) !== 1
            || \in_array($scheme[1], ['http', 'https', 'mailto', 'tel'], true)
            || str_starts_with($address, 'data:image/');
    }
}
