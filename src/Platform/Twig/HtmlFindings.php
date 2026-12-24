<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Twig;

use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\LeftOut;

/**
 * What ScriptFreeHtml takes out of a piece of HTML and why, for whoever writes it (design 73). The rules are
 * PlainHtml's; the HTML is read here as text, so each has its line. It is a help while writing, never a check: what
 * reaches a page is what ScriptFreeHtml wrote.
 */
final class HtmlFindings
{
    /** Elements that go with what they hold. */
    private const array WHOLE = ['template', 'noscript', 'iframe', 'object', 'embed', 'math', 'title', 'foreignobject'];

    /**
     * @param string|null    $owner  whose HTML it is: its own data attributes, ids and field names stay
     * @param Addresses|null $within the sites it may lead to and load from; without it, any
     *
     * @return list<LeftOut>
     */
    public static function of(string $html, ?string $owner, ?Addresses $within = null): array
    {
        // A comment goes without a word: its tags are none. Its lines are kept.
        $html = (string) preg_replace_callback('/<!--.*?-->/s', static fn(array $comment): string => preg_replace('/[^\n]/', ' ', $comment[0]) ?? '', $html);
        $found = [];
        foreach ([...self::running($html), ...self::notShown($html, $owner, $within)] as [$offset, $why, $runs]) {
            $found[] = new LeftOut(substr_count($html, "\n", 0, $offset) + 1, $why, $runs);
        }

        return $found;
    }

    /** @return list<array{int, Text, true}> */
    private static function running(string $html): array
    {
        $found = [];
        preg_match_all('/<script\b(?![^>]*\btype\s*=\s*["\']?application\/(?:ld\+)?json\b)/i', $html, $scripts, \PREG_OFFSET_CAPTURE);
        foreach ($scripts[0] as [, $offset]) {
            $found[] = [$offset, Text::of('A script is taken out: none runs in this HTML.'), true];
        }
        preg_match_all('/<[a-z][^>]*?\s(on[a-z]+)\s*=/i', $html, $handlers, \PREG_OFFSET_CAPTURE);
        foreach ($handlers[0] as $index => [, $offset]) {
            $found[] = [$offset, Text::of('The "%s" attribute is taken out: it would run a script.', $handlers[1][$index][0]), true];
        }
        preg_match_all('/\s(?:href|src|action|formaction)\s*=\s*["\']?\s*javascript:/i', $html, $addresses, \PREG_OFFSET_CAPTURE);
        foreach ($addresses[0] as [, $offset]) {
            $found[] = [$offset, Text::of('A javascript: address is taken out: it would run a script.'), true];
        }

        return $found;
    }

    /** @return list<array{int, Text, false}> */
    private static function notShown(string $html, ?string $owner, ?Addresses $within): array
    {
        $found = [];
        $pictures = 0;
        preg_match_all('~<(/?)([a-zA-Z][a-zA-Z0-9-]*)((?:\s+[^\s=>/"\']+(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]*))?)*)\s*/?>~', $html, $tags, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);
        foreach ($tags as $tag) {
            [$closing, $name, $attributes, $offset] = [$tag[1][0] !== '', strtolower($tag[2][0]), $tag[3][0], $tag[0][1]];
            $picture = $pictures > 0 || $name === 'svg';
            if ($name === 'svg' && !str_ends_with($tag[0][0], '/>')) {
                $pictures = max(0, $pictures + ($closing ? -1 : 1));
            }
            if ($closing || $name === 'script') {
                continue;
            }
            $why = self::element($name, $picture);
            foreach ($why !== null ? [$why] : self::attributes($name, $attributes, $picture, $owner, $within) as $reason) {
                $found[] = [$offset, $reason, false];
            }
        }

        return $found;
    }

    private static function element(string $name, bool $picture): ?Text
    {
        return match (true) {
            PlainHtml::element($name, $picture) => null,
            $name === 'style' => Text::of('A <style> is taken out: the theme styles the page, and a style attribute says how its own element looks.'),
            \in_array($name, self::WHOLE, true) => Text::of('A <%s> is taken out with what it holds: only elements known to show something stay.', $name),
            default => Text::of('The tags of a <%s> are taken out and what it holds stays: only elements known to show something stay.', $name),
        };
    }

    /** @return list<Text> */
    private static function attributes(string $name, string $attributes, bool $picture, ?string $owner, ?Addresses $within): array
    {
        $found = [];
        preg_match_all('~\s([^\s=>/"\']+)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]*)))?~', $attributes, $pairs, \PREG_SET_ORDER);
        foreach ($pairs as $pair) {
            $attribute = strtolower($pair[1]);
            $value = html_entity_decode(($pair[2] ?? '') . ($pair[3] ?? '') . ($pair[4] ?? ''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
            if ($attribute === 'style') {
                foreach (array_filter(array_map('trim', explode(';', $value)), static fn(string $declaration): bool => $declaration !== '' && PlainHtml::style($declaration) === '') as $declaration) {
                    $found[] = Text::of('The style "%s" is taken out: a style attribute sets how its element looks, not where it stands on the page or what it loads.', self::short($declaration));
                }
                continue;
            }
            // Handlers and javascript: addresses are said by running().
            if (str_starts_with($attribute, 'on') || preg_match('/^\s*javascript:/i', $value) === 1 || $value === '' && PlainHtml::named($name, $attribute, $owner)) {
                continue;
            }
            if (PlainHtml::attribute($name, $attribute, $value, $picture, $owner, $within)) {
                continue;
            }
            if (PlainHtml::attribute($name, $attribute, $value, $picture, $owner)) {
                // A template's, its host still to be filled in: what is printed is judged then.
                if (preg_match('~^\s*(?:https?:)?//[^/?#]*\s~i', $value) === 1) {
                    continue;
                }
                $found[] = Text::of('The "%1$s" attribute is taken out: "%2$s" is not on the shop\'s site, nor on one its author names for the owner to agree to.', $attribute, self::short($value));
                continue;
            }
            $found[] = match (true) {
                !$picture && ($attribute === 'id' || $attribute === 'name') && PlainHtml::named($name, $attribute, $owner) => Text::of('The %1$s "%2$s" is taken out: name it x-%3$s-…, which no other script or form reads.', $attribute, self::short($value), $owner ?? '<id>'),
                str_starts_with($attribute, 'data-') => Text::of('The "%1$s" attribute is taken out: name it %2$s-…, which no other script reads.', self::short($attribute), PlainHtml::dataPrefix($owner ?? '<id>')),
                !$picture && PlainHtml::named($name, $attribute, $owner) => Text::of('The "%1$s" attribute is taken out: "%2$s" is not what it may say.', $attribute, self::short($value)),
                default => Text::of('The "%1$s" attribute is taken out of a <%2$s>: only attributes known to show something stay.', self::short($attribute), $name),
            };
        }

        return $found;
    }

    private static function short(string $text): string
    {
        return mb_strimwidth($text, 0, 60, '…');
    }
}
