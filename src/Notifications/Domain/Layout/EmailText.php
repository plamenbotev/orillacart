<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

use OrillaCart\Notifications\Domain\EmailRuleViolation;

/**
 * The words of an email's piece, as HTML of what mail programs show in a line: bold, italic, underlined, struck out,
 * line breaks and links to the web, mail and telephones. Read as a browser reads it and written anew with only that, so
 * nothing else gets into an email, however it was written. Values stand in it by name: {order_number}.
 */
final class EmailText
{
    public const int MAX_LENGTH = 5000;

    /** What each element is written as; what is not named here is left out, its words stay. */
    private const array ELEMENTS = ['strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u', 's' => 's', 'del' => 's'];

    /** Elements whose words are not words to read. */
    private const array SILENT = ['script', 'style', 'template', 'title', 'textarea', 'noscript', 'iframe', 'select', 'svg', 'math'];

    private const array BLOCKS = ['p', 'div', 'li', 'tr', 'td', 'th', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote'];

    /** A value's name: a word of the shop's, or an extension's field, such as {order.courier.note}. */
    private const string VALUE = '/\{([a-z][a-z0-9_]*(?:\.[a-z0-9][A-Za-z0-9_-]*){0,2})\}/';

    /**
     * The words as they are kept and sent.
     *
     * @throws EmailRuleViolation for one too long
     */
    public static function clean(string $html): string
    {
        if (!str_contains($html, '<') && !str_contains($html, '&')) {
            return self::fitting(self::escape(trim($html)));
        }
        $document = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>' . $html . '</body></html>', \LIBXML_NOERROR, 'UTF-8');

        return self::fitting(trim($document->body === null ? '' : self::written($document->body)));
    }

    /** Plain words as an email's text: what looks like markup in them is written out. */
    public static function plain(string $words): string
    {
        return self::escape($words);
    }

    /** The words alone, as a subject or a button has them. */
    public static function words(string $text): string
    {
        return html_entity_decode(strip_tags((string) preg_replace('#<br>#', ' ', $text)), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }

    /** An address a link or a button may go to: the web, mail or a telephone; null for any other. */
    public static function address(string $url): ?string
    {
        $url = trim($url);
        if (preg_match('/[\x00-\x20"<>\\\\^`{|}]/', $url) === 1) {
            return null;
        }

        return preg_match('#^(https?://[^/?\#]+|mailto:[^/?]+@|tel:[+0-9])#i', $url) === 1 ? $url : null;
    }

    /**
     * Where the links of a cleaned text go.
     *
     * @return list<string>
     */
    public static function links(string $text): array
    {
        preg_match_all('/<a href="([^"]*)"/', $text, $found);

        return array_map(static fn(string $address): string => html_entity_decode($address, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'), $found[1]);
    }

    /**
     * The values the text names.
     *
     * @return list<string>
     */
    public static function values(string $text): array
    {
        preg_match_all(self::VALUE, $text, $found);

        return array_values(array_unique($found[1]));
    }

    /**
     * The text with its values, each already written for where it stands; null when it names values and all of them
     * are empty: there is nothing to say then.
     *
     * @param \Closure(string): ?string $value by name; null for one the email does not have, which stays as it is written
     */
    public static function filled(string $text, \Closure $value): ?string
    {
        $named = false;
        $said = false;
        $filled = (string) preg_replace_callback(self::VALUE, static function (array $name) use ($value, &$named, &$said): string {
            $given = $value($name[1]);
            if ($given === null) {
                return $name[0];
            }
            $named = true;
            $said = $said || trim($given) !== '';

            return $given;
        }, $text);

        return $named && !$said ? null : $filled;
    }

    private static function written(\Dom\Node $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node instanceof \Dom\Text) {
                $html .= self::escape((string) preg_replace('/[\r\n\t]+/', ' ', $node->data));
            } elseif ($node instanceof \Dom\Element) {
                $html .= self::element($node);
            }
        }

        return $html;
    }

    private static function element(\Dom\Element $element): string
    {
        $name = strtolower($element->localName);
        if ($name === 'br') {
            return '<br>';
        }
        if (\in_array($name, self::SILENT, true)) {
            return '';
        }
        $inside = self::written($element);
        if (\in_array($name, self::BLOCKS, true)) {
            // Paragraphs pasted into one text stay apart.
            return $inside . ' ';
        }
        if ($name === 'a') {
            $address = self::address($element->getAttribute('href') ?? '');

            return $address === null || trim($inside) === '' ? $inside : '<a href="' . htmlspecialchars($address, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8') . '">' . $inside . '</a>';
        }
        $written = self::ELEMENTS[$name] ?? null;

        return $written === null || $inside === '' ? $inside : "<{$written}>{$inside}</{$written}>";
    }

    /** Quotes stay as they are, as the editor writes a text: it is never put into an attribute. */
    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_NOQUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }

    private static function fitting(string $text): string
    {
        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new EmailRuleViolation('A text of an email has up to %d characters.', 'orillacart_email_text_length', values: [self::MAX_LENGTH]);
        }

        return $text;
    }
}
