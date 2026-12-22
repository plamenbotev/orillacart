<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Html;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * HTML put together at random from what has fooled cleaners before (PLAN 1285): elements whose text is read another
 * way, tables, pictures and formulas, comments and sections left open, handlers and addresses written oddly. The same
 * seed makes the same pieces, so what a test finds can be found again.
 */
final class HostileHtml
{
    private const array TAGS = [
        'p', 'b', 'a', 'div', 'span', 'img', 'button', 'input', 'select', 'option', 'textarea', 'pre', 'details', 'video',
        'table', 'tbody', 'tr', 'td', 'caption', 'colgroup', 'col', 'li', 'ul', 'br', 'h1', 'label', 'svg', 'g', 'path', 'use', 'image', 'desc',
        'script', 'style', 'link', 'meta', 'base', 'iframe', 'object', 'embed', 'form', 'template', 'noscript', 'title', 'xmp',
        'plaintext', 'noembed', 'noframes', 'math', 'mi', 'mtext', 'mglyph', 'malignmark', 'annotation-xml', 'foreignObject',
        'animate', 'set', 'listing', 'frameset', 'body', 'html', 'head', 'x-box', 'marquee', 'dialog', 'portal', 'nobr', 'applet',
    ];

    private const array ATTRIBUTES = [
        'href', 'src', 'srcset', 'poster', 'xlink:href', 'action', 'formaction', 'srcdoc', 'data', 'style', 'class', 'id', 'name',
        'onclick', 'onerror', 'ONLOAD', 'onfocus', 'autofocus', 'type', 'rel', 'http-equiv', 'content', 'is', 'popover', 'ping',
        'data-wp-on--click', 'data-x-toy-n', 'title', 'alt', 'target', 'attributeName', 'to', 'values', 'fill', 'encoding', 'nonce', 'slot',
    ];

    private const array VALUES = [
        'javascript:alert(1)', 'JaVaScRiPt:alert(1)', "java\tscript:alert(1)", "\x01javascript:alert(1)", '&#106;avascript:alert(1)', 'java&Tab;script&colon;alert(1)',
        'data:text/html,<script>alert(1)</script>', 'vbscript:x', '//evil.example/x', 'https://shop.example/', '#a', 'url(javascript:alert(1))', 'url(//evil.example)',
        'position:fixed;color:red', 'color:red;background:url(//evil.example)', 'width:expression(alert(1))', 'co\\6cor:red', 'alert(1)', 'text/javascript', 'application/json',
        'text/html', 'module', 'refresh', '0;url=javascript:alert(1)', 'stylesheet', 'a"onclick="alert(1)', "a'onclick='alert(1)", '`onclick=alert(1)', '><script>alert(1)</script>',
        '-->', '[gallery]', 'x 1x, javascript:alert(1) 2x', '_top', 'onclick', '', "\u{2028}", "\x00", '&quot;&gt;&lt;script&gt;', '</title><script>alert(1)</script>',
    ];

    private const array LOOSE = [
        'text', 'a < b', '<', '</', '<!', '<!-', '<!--', '-->', '--!>', '<!-->', '<!--->', '<![CDATA[', ']]>', '<?php', '?>', '</ x>', '<>', '&lt;script&gt;', '&#60;img&#62;', '&', '"', "'", '=', '/', '>',
        '[caption]', "\x00", "\u{feff}", "\r\n", '</p>', '</br>', '</script >', '</style/>', '</textarea>', '</title>', '</svg>', '</math>', '</table>', '</template>', '</select>',
        '<!-- wp:html {"a":"--><script>alert(1)</script>"} -->', '<!-- wp:paragraph -->', '{"a":"</script><script>alert(1)</script>"}', '<!doctype html>', '<!-- x --!><script>alert(1)</script>',
        "\xC3", "\xF0\x9F",
    ];

    private readonly Randomizer $random;

    public function __construct(int $seed)
    {
        $this->random = new Randomizer(new Xoshiro256StarStar($seed));
    }

    public function piece(): string
    {
        $html = '';
        $open = [];
        for ($i = $this->random->getInt(1, 14); $i > 0; --$i) {
            $html .= match ($this->random->getInt(0, 9)) {
                0, 1, 2, 3, 4 => $this->tag($open),
                5, 6 => $this->end($open),
                7 => $this->of(self::VALUES),
                default => $this->of(self::LOOSE),
            };
        }

        return $html;
    }

    /** @param list<string> $open */
    private function tag(array &$open): string
    {
        $name = $this->of(self::TAGS);
        $open[] = $name;
        $html = '<' . ($this->chance(5) ? strtoupper($name) : $name);
        for ($i = $this->random->getInt(0, 3); $i > 0; --$i) {
            $html .= $this->of([' ', '/', "\n", "\t", "\f", ' / ']) . $this->of(self::ATTRIBUTES);
            if (!$this->chance(8)) {
                $quote = $this->of(['"', '"', "'", '']);
                $html .= $this->of(['=', ' = ', '=']) . $quote . $this->of(self::VALUES) . ($this->chance(25) ? '' : $quote);
            }
        }

        // Now and then a tag is left open, for what follows it to be read as its attributes.
        return $html . $this->of(['>', '>', '>', '>', '>', '>', '/>', '', ' ']);
    }

    /** @param list<string> $open */
    private function end(array &$open): string
    {
        return '</' . ($open !== [] && !$this->chance(3) ? array_pop($open) : $this->of(self::TAGS)) . '>';
    }

    private function chance(int $one): bool
    {
        return $this->random->getInt(1, $one) === 1;
    }

    /** @param non-empty-list<string> $list */
    private function of(array $list): string
    {
        return $list[$this->random->getInt(0, \count($list) - 1)];
    }
}
