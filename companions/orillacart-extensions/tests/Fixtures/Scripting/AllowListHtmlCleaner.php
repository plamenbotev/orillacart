<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Scripting;

use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\HtmlCleaner;

/**
 * The extension HTML cleaning in unit tests, stricter than the shop's (KsesHtmlCleaner): only a few elements stay,
 * with a class, an href to a path or https, and an alt; scripts and styles go with what they hold, any other tag
 * goes and its text stays.
 */
final class AllowListHtmlCleaner implements HtmlCleaner
{
    private const array ELEMENTS = ['p', 'div', 'span', 'ul', 'ol', 'li', 'a', 'strong', 'em', 'b', 'i', 'h2', 'h3', 'img', 'br'];

    /** @var list<?string> whose HTML each cleaning was */
    public array $cleaned = [];

    /** Stricter than the shop's here too: a template's data scripts go with the rest. */
    public function template(string $html, string $extension, bool $part = false, ?Addresses $within = null): string
    {
        return $this->clean($html, $extension, $part, $within);
    }

    public function clean(string $html, ?string $extension = null, bool $part = false, ?Addresses $within = null): string
    {
        $this->cleaned[] = $extension;
        $html = (string) preg_replace('~<(script|style)\b.*?</\1\s*>~is', '', $html);

        return (string) preg_replace_callback('~<(/?)([a-zA-Z][a-zA-Z0-9-]*)([^>]*)>~', static function (array $tag) use ($within): string {
            $name = strtolower($tag[2]);
            if (!\in_array($name, self::ELEMENTS, true)) {
                return '';
            }
            $kept = '';
            preg_match_all('~\s(class|href|alt)="([^"]*)"~', $tag[3], $attributes, PREG_SET_ORDER);
            foreach ($attributes as [, $attribute, $value]) {
                if ($attribute === 'href' && preg_match('~^(?:/|https://)~', html_entity_decode($value)) !== 1 || $attribute === 'href' && $within?->allows(html_entity_decode($value)) === false) {
                    continue;
                }
                $kept .= ' ' . $attribute . '="' . $value . '"';
            }

            return '<' . $tag[1] . $name . $kept . '>';
        }, $html);
    }
}
