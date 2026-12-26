<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain\View;

/**
 * Reads an extension's template (design 83): HTML with tags in double braces, and nothing else a template can do.
 *
 * - `{{ name }}`, `{{ order.total }}`: a value of the data, escaped where it is printed;
 * - `{{ . }}`: the current item of a section;
 * - `{{ "Add to cart" }}`: words, in the language shown, from the extension's translations;
 * - `{{#products}}…{{/products}}`: the section for each item of a list, once for a map or a value that is set,
 *   not at all for one that is empty, false or missing;
 * - `{{^products}}…{{/products}}`: the section when the value is empty, false or missing;
 * - `{{> parts/card.html }}`: a template of the extension's own, with the data as it stands;
 * - `{{! a note }}`: nothing.
 *
 * No expressions, filters, calls or raw output: the script prepares every value. What it reads is a list of
 * nodes (ViewNode), each text, a value, words, a partial or a section: a template is run as data, never as code.
 */
final class ViewParser
{
    /** How deep sections nest. */
    public const int DEPTH = 16;

    /** A template's own path: lowercase segments of letters, digits, `_`, `.` and `-`, ending in `.html`. */
    public const string PATH = '~^(?:[a-z0-9_][a-z0-9_.-]*/)*[a-z0-9_][a-z0-9_.-]*\.html\z~';

    /** A name in a path: what the language allows a variable or a map's key read with `.`. */
    private const string NAME = '[A-Za-z_][A-Za-z0-9_]*';

    /** @var list<array{string, string, int}> each piece: its kind (text or the tag's sigil, '' for a value), what it holds, its line */
    private array $pieces = [];

    private int $at = 0;

    private function __construct() {}

    /**
     * @return list<ViewNode>
     *
     * @throws ViewSyntaxError
     */
    public static function parse(string $source): array
    {
        if (preg_match('//u', $source) !== 1) {
            throw new ViewSyntaxError('A template is UTF-8 text', 1);
        }
        $parser = new self();
        $parser->split($source);
        $nodes = $parser->nodes(null, 0);
        if ($parser->at < \count($parser->pieces)) {
            [, $closed, $line] = $parser->pieces[$parser->at];

            throw new ViewSyntaxError(\sprintf('{{/%s}} closes no section', $closed), $line);
        }

        return $nodes;
    }

    /** The source cut into text and tags. */
    private function split(string $source): void
    {
        $at = 0;
        $line = 1;
        $counted = 0;
        $length = \strlen($source);
        while ($at < $length) {
            $open = strpos($source, '{{', $at);
            if ($open === false) {
                $this->pieces[] = ['text', substr($source, $at), 0];
                break;
            }
            if ($open > $at) {
                $this->pieces[] = ['text', substr($source, $at, $open - $at), 0];
            }
            $line += substr_count($source, "\n", $counted, $open - $counted);
            $counted = $open;
            $close = strpos($source, '}}', $open + 2);
            if ($close === false) {
                throw new ViewSyntaxError('A tag opened with {{ is not closed with }}', $line);
            }
            $tag = trim(substr($source, $open + 2, $close - $open - 2));
            $at = $close + 2;
            if (str_contains($tag, '{{') || str_contains($tag, "\n")) {
                throw new ViewSyntaxError('A tag is on one line, between one {{ and its }}', $line);
            }
            $sigil = \in_array($tag[0] ?? '', ['!', '#', '^', '/', '>', '{', '&'], true) ? $tag[0] : '';
            $this->pieces[] = [$sigil, $sigil === '' ? $tag : trim(substr($tag, 1)), $line];
        }
    }

    /**
     * The nodes up to the end of the section open on `$open` (its path), or of the template.
     *
     * @param list<string>|null $open
     *
     * @return list<ViewNode>
     */
    private function nodes(?array $open, int $depth): array
    {
        $nodes = [];
        while ($this->at < \count($this->pieces)) {
            [$kind, $text, $line] = $this->pieces[$this->at];
            if ($kind === '/') {
                if ($open === null) {
                    return $nodes;
                }
                if (self::path($text, $line) !== $open) {
                    throw new ViewSyntaxError(\sprintf('{{/%s}} closes {{#%s}}: close the inner section first', $text, implode('.', $open)), $line);
                }
                ++$this->at;

                return $nodes;
            }
            ++$this->at;
            $node = match ($kind) {
                'text' => ViewNode::text($text),
                '!' => null,
                '#', '^' => $this->section($text, $kind === '^', $line, $depth),
                '>' => self::partial($text, $line),
                '{', '&' => throw new ViewSyntaxError('A template prints every value escaped: HTML comes only from html.clean() or view(), which the script gives as a value', $line),
                default => self::value($text, $line),
            };
            if ($node !== null) {
                $nodes[] = $node;
            }
        }
        if ($open !== null) {
            throw new ViewSyntaxError(\sprintf('The section {{#%s}} is not closed with {{/%1$s}}', implode('.', $open)), $this->lineOfOpen());
        }

        return $nodes;
    }

    private function section(string $text, bool $inverted, int $line, int $depth): ViewNode
    {
        if ($depth >= self::DEPTH) {
            throw new ViewSyntaxError(\sprintf('Sections nest at most %d deep', self::DEPTH), $line);
        }
        $path = self::path($text, $line);
        $this->opened[] = $line;
        $nodes = $this->nodes($path, $depth + 1);
        array_pop($this->opened);

        return ViewNode::section($path, $inverted, $nodes);
    }

    /** @var list<int> the lines of the sections open, for the one left unclosed */
    private array $opened = [];

    private function lineOfOpen(): int
    {
        return $this->opened[\count($this->opened) - 1] ?? 1;
    }

    private static function partial(string $path, int $line): ViewNode
    {
        if (preg_match(self::PATH, $path) !== 1) {
            throw new ViewSyntaxError(\sprintf('{{> %s}}: a partial is a template of the extension\'s own, such as "parts/card.html" (lowercase letters, digits, _, ., - and /)', $path), $line);
        }

        return ViewNode::partial($path);
    }

    private static function value(string $tag, int $line): ViewNode
    {
        if (str_starts_with($tag, '"') || str_starts_with($tag, "'")) {
            if (preg_match('/^"([^"\\\\]+)"\z/', $tag, $words) !== 1) {
                throw new ViewSyntaxError('Words are written in double quotes, with no quote or backslash inside: {{ "Add to cart" }}', $line);
            }

            return ViewNode::words($words[1], $line);
        }

        return ViewNode::value(self::path($tag, $line));
    }

    /** @return list<string> */
    private static function path(string $path, int $line): array
    {
        if ($path === '.') {
            return [];
        }
        if (preg_match('/^' . self::NAME . '(?:\.' . self::NAME . ')*\z/', $path) !== 1) {
            throw new ViewSyntaxError(\sprintf('{{ %s }}: a template prints a name of its data (order.total) or the current item ({{ . }}); it works nothing out: the script does', $path), $line);
        }

        return explode('.', $path);
    }
}
