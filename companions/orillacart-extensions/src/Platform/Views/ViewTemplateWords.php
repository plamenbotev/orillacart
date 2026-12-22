<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Views;

use OrillaCart\Packages\Application\TemplateWords;
use OrillaCart\Platform\Twig\PlainHtml;
use OrillaCart\Scripting\Domain\View\ViewNode;
use OrillaCart\Scripting\Domain\View\ViewParser;
use OrillaCart\Scripting\Domain\View\ViewSyntaxError;

/**
 * An extension's templates read as the shop renders them (design 83): their words for translators (design 57),
 * what stops one reading, and what in their own text a page would not keep (design 73), each with its line.
 */
final readonly class ViewTemplateWords implements TemplateWords
{
    public function of(string $path, string $source): array
    {
        try {
            return self::words(ViewParser::parse($source));
        } catch (ViewSyntaxError) {
            return [];
        }
    }

    /**
     * @param list<ViewNode> $nodes
     *
     * @return list<array{text: string, plural: ?string, context: string, line: int}>
     */
    private static function words(array $nodes): array
    {
        $words = [];
        foreach ($nodes as $node) {
            if ($node->kind === ViewNode::WORDS) {
                $words[] = ['text' => $node->text, 'plural' => null, 'context' => '', 'line' => $node->line];
            } elseif ($node->kind === ViewNode::SECTION) {
                $words = [...$words, ...self::words($node->nodes)];
            }
        }

        return $words;
    }

    public function problem(string $extension, string $path, string $source): ?array
    {
        try {
            ViewParser::parse($source);
        } catch (ViewSyntaxError $e) {
            return ['line' => $e->sourceLine, 'message' => $e->getMessage()];
        }

        return null;
    }

    public function code(string $path, string $source, ?string $extension = null, bool $screen = false): array
    {
        // The template's own text: its tags blanked, their lines kept.
        $text = (string) preg_replace_callback('/\{\{.*?\}\}/s', static fn(array $tag): string => preg_replace('/[^\n]/', ' ', $tag[0]) ?? '', $source);
        $found = [];
        $rules = [
            '/<script\b(?![^>]*\btype\s*=\s*["\']?application\/(?:ld\+)?json\b)/i' => 'A script does not run in an extension\'s HTML: an extension\'s code runs in a frame of its own (design 83).',
            '/<[a-z][^>]*?\s(on[a-z]+)\s*=/i' => 'An "%s" attribute does not run in an extension\'s HTML: an extension\'s code runs in a frame of its own (design 83).',
            '/\s(?:href|src|action|formaction)\s*=\s*["\']?\s*javascript:/i' => 'A javascript: address does not run in an extension\'s HTML: an extension\'s code runs in a frame of its own (design 83).',
        ];
        foreach ($rules as $pattern => $message) {
            if (preg_match_all($pattern, $text, $matches, \PREG_OFFSET_CAPTURE) > 0) {
                foreach ($matches[0] as $index => [$match, $offset]) {
                    $found[] = ['line' => substr_count($text, "\n", 0, $offset) + 1, 'message' => \sprintf($message, $matches[1][$index][0] ?? '')];
                }
            }
        }
        foreach ($screen ? [] : self::notAllowed($text, $extension) as [$offset, $message]) {
            $found[] = ['line' => substr_count($text, "\n", 0, $offset) + 1, 'message' => $message];
        }

        return $found;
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
                $found[] = [$offset, 'A <style> is taken out of an extension\'s HTML: the theme styles it, with WordPress\'s block classes and the style attributes it allows; an extension with a design of its own shows in a frame.'];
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
}
