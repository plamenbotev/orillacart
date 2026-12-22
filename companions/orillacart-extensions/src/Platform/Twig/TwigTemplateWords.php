<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Packages\Application\TemplateWords;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Shared\View\TemplateNames;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FunctionExpression;
use Twig\Node\Node;
use Twig\Node\TextNode;
use Twig\Source;

/** Reads an extension's templates with the storefront's Twig: their words, and what stops them compiling. */
final readonly class TwigTemplateWords implements TemplateWords
{
    public function __construct(private Environment $twig) {}

    public function of(string $path, string $source): array
    {
        try {
            // Not marked as an extension's: the calls are read as the template wrote them.
            $tree = $this->twig->parse($this->twig->tokenize(new Source($source, $path)));
        } catch (Error) {
            return [];
        }
        $words = [];
        self::walk($tree, $words);

        return $words;
    }

    public function problem(string $extension, string $path, string $source): ?array
    {
        try {
            $this->twig->parse($this->twig->tokenize(new Source($source, $path, TemplateNames::sourcePath($extension, $path))));
        } catch (Error $e) {
            return ['line' => max(1, $e->getTemplateLine()), 'message' => $e->getRawMessage()];
        }

        return null;
    }

    public function assets(string $path, string $source): array
    {
        try {
            $tree = $this->twig->parse($this->twig->tokenize(new Source($source, $path)));
        } catch (Error) {
            return [];
        }
        $assets = [];
        self::walkAssets($tree, $assets);

        return $assets;
    }

    public function code(string $path, string $source, ?string $extension = null): array
    {
        try {
            $tree = $this->twig->parse($this->twig->tokenize(new Source($source, $path)));
        } catch (Error) {
            return [];
        }
        $found = [];
        self::walkText($tree, $found, $extension);

        return $found;
    }

    /**
     * @param list<array{line: int, message: string}> $found
     */
    private static function walkText(Node $node, array &$found, ?string $extension): void
    {
        if ($node instanceof TextNode) {
            $data = $node->getAttribute('data');
            $text = \is_string($data) ? $data : '';
            $rules = [
                '/<script\b(?![^>]*\btype\s*=\s*["\']?application\/(?:ld\+)?json\b)/i' => 'An inline script does not run in an extension\'s template: put it in a file under assets/ and print it with asset() (assets: scripts), with what it needs as json_data(…).',
                '/<[a-z][^>]*?\s(on[a-z]+)\s*=/i' => 'An "%s" attribute does not run in an extension\'s template: listen for the event in a script under assets/ (addEventListener).',
                '/\s(?:href|src|action|formaction)\s*=\s*["\']?\s*javascript:/i' => 'A javascript: address does not run in an extension\'s template: listen for the click in a script under assets/.',
            ];
            foreach ($rules as $pattern => $message) {
                if (preg_match_all($pattern, $text, $matches, \PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($matches[0] as $index => [$match, $offset]) {
                        $found[] = ['line' => $node->getTemplateLine() + substr_count($text, "\n", 0, $offset), 'message' => \sprintf($message, $matches[1][$index][0] ?? '')];
                    }
                }
            }
            foreach (self::notAllowed($text, $extension) as [$offset, $message]) {
                $found[] = ['line' => $node->getTemplateLine() + substr_count($text, "\n", 0, $offset), 'message' => $message];
            }
        }
        foreach ($node as $child) {
            self::walkText($child, $found, $extension);
        }
    }

    /**
     * The elements and attributes in the text that PlainHtml does not allow, by where each is: a picture's (inside
     * `<svg>`) are left to the cleaner, handlers and scripts to the rules above.
     *
     * @return list<array{int, string}>
     */
    private static function notAllowed(string $text, ?string $extension): array
    {
        $found = [];
        $picture = 0;
        preg_match_all('~<(/?)([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[^\s=>/"\']+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?)*)\s*/?>~', $text, $tags, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($tags as $tag) {
            [$closing, $name, $attributes, $offset] = [$tag[1][0], strtolower($tag[2][0]), $tag[3][0], $tag[0][1]];
            if ($name === 'svg') {
                $picture += $closing === '' ? 1 : -1;
                continue;
            }
            if ($closing !== '' || $picture > 0 || $name === 'script') {
                continue;
            }
            if ($name === 'style') {
                $found[] = [$offset, 'A <style> is taken out of an extension\'s HTML: put the CSS in a file under assets/ and print it with asset() (assets: serve).'];
                continue;
            }
            if (!PlainHtml::element($name, false)) {
                $found[] = [$offset, \sprintf('A <%s> is taken out of an extension\'s HTML, with %s: it holds only elements known to show something (docs/extension-scripts-guide.md, "What a template may print").', $name, \in_array($name, ['template', 'noscript', 'iframe', 'object', 'embed', 'math', 'title'], true) ? 'what it holds' : 'its tags (what it holds stays)')];
                continue;
            }
            preg_match_all('~\s([^\s=>/"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]*)))?~', $attributes, $pairs, \PREG_SET_ORDER);
            foreach ($pairs as $pair) {
                $attribute = strtolower($pair[1]);
                $value = ($pair[2] ?? '') . ($pair[3] ?? '') . ($pair[4] ?? '');
                if ($attribute === 'style' && $value !== '') {
                    foreach (array_filter(array_map('trim', explode(';', $value)), static fn(string $d): bool => $d !== '') as $declaration) {
                        if (PlainHtml::style($declaration) === '') {
                            $found[] = [$offset, \sprintf('The style "%s" is taken out of an extension\'s HTML: a style attribute sets how its element looks, not where it stands on the page or what it loads (docs/extension-scripts-guide.md, "What a template may print").', $declaration)];
                        }
                    }
                    continue;
                }
                if (($attribute === 'id' || $attribute === 'name') && $value !== '' && !PlainHtml::attribute($name, $attribute, $value, false, $extension)) {
                    $found[] = [$offset, \sprintf('The %s "%s" is taken out of an extension\'s HTML: name it x-%s-…, which no other script or form reads.', $attribute, $value, $extension ?? '<id>')];
                    continue;
                }
                if (!str_starts_with($attribute, 'on') && !PlainHtml::named($name, $attribute, $extension)) {
                    $found[] = [$offset, str_starts_with($attribute, 'data-')
                        ? \sprintf('The "%s" attribute is taken out of an extension\'s HTML: name its data attributes %s-…, which no other script reads.', $attribute, PlainHtml::dataPrefix($extension ?? '<id>'))
                        : \sprintf('The "%s" attribute is taken out of a <%s> in an extension\'s HTML: it holds only attributes known to show something.', $attribute, $name)];
                }
            }
        }

        return $found;
    }

    /**
     * @param list<array{name: string, line: int}> $assets
     */
    private static function walkAssets(Node $node, array &$assets): void
    {
        if ($node instanceof FunctionExpression && $node->getAttribute('name') === ExtensionWordsVisitor::ASSET) {
            foreach ($node->getNode('arguments') as $arg) {
                if ($arg instanceof ConstantExpression && \is_string($arg->getAttribute('value'))) {
                    $assets[] = ['name' => $arg->getAttribute('value'), 'line' => $node->getTemplateLine()];
                }
                break;
            }
        }
        foreach ($node as $child) {
            self::walkAssets($child, $assets);
        }
    }

    /**
     * @param list<array{text: string, plural: ?string, context: string, line: int}> $words
     */
    private static function walk(Node $node, array &$words): void
    {
        if ($node instanceof FunctionExpression && \is_string($name = $node->getAttribute('name')) && isset(Compiler::WORDS[$name])) {
            $args = [];
            foreach ($node->getNode('arguments') as $arg) {
                $args[] = $arg instanceof ConstantExpression && \is_string($arg->getAttribute('value')) ? $arg->getAttribute('value') : null;
            }
            [$text, $plural, $context] = array_map(static fn(?int $index): ?string => $index === null ? null : ($args[$index] ?? null), Compiler::WORDS[$name]);
            if ($text !== null && $text !== '' && (Compiler::WORDS[$name][1] === null || $plural !== null)) {
                $words[] = ['text' => $text, 'plural' => $plural, 'context' => $context ?? '', 'line' => $node->getTemplateLine()];
            }
        }
        foreach ($node as $child) {
            self::walk($child, $words);
        }
    }
}
