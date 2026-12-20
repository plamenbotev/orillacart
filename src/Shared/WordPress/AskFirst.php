<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/**
 * The one owner of a page that asks before a link is used (PLAN 1215): a link someone else may have sent (a cart
 * reminder, an agent's cart, an account link) changes what this browser holds, so it shows one button that posts
 * back to the same address, and only that post goes on.
 *
 * Every such page is kept out of caches, search engines and the referrer, and out of another site's frames, where a
 * click could be led onto its button. The answer counts only when the browser says it came from the shop's own page:
 * another site's page can post the same field without a click, and nothing else protects the post (a visitor has
 * no nonce of their own). The cart reminder's copy of this page had lost both safeguards its agent copy kept.
 */
final class AskFirst
{
    /** The headers every such page sends, its question and whatever it answers with (a redirect, an error). */
    public static function protect(): void
    {
        if (headers_sent()) {
            return;
        }
        nocache_headers();
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex');
        header('X-Frame-Options: DENY');
        header("Content-Security-Policy: frame-ancestors 'none'");
    }

    /**
     * The question: the text, and a button that posts the field back to the same address.
     *
     * @param string $field the field that confirmed() then looks for
     */
    public static function ask(string $text, string $field, string $button, string $title): never
    {
        self::protect();
        $form = \sprintf(
            '<p>%s</p><form method="post"><input type="hidden" name="%s" value="1"><p><button type="submit" class="button">%s</button></p></form>',
            esc_html($text),
            esc_attr($field),
            esc_html($button),
        );
        wp_die($form, esc_html($title), ['response' => 200]);
    }

    /**
     * Whether the visitor pressed the button on the shop's own page: a post with the field, that the browser says
     * came from this site. A post that says neither where it came from is asked again.
     */
    public static function confirmed(string $field): bool
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST[$field] ?? null) !== '1') {
            return false;
        }
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
        if (\is_string($site)) {
            return $site === 'same-origin';
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $home = wp_parse_url(home_url('/'));
        $from = \is_string($origin) ? wp_parse_url($origin) : false;
        if (!\is_array($home) || !\is_array($from)) {
            return false;
        }
        $part = static fn(array $url, string $key): string => \is_scalar($url[$key] ?? null) ? strtolower((string) $url[$key]) : '';

        return $part($from, 'scheme') === $part($home, 'scheme') && $part($from, 'host') === $part($home, 'host') && $part($from, 'port') === $part($home, 'port');
    }
}
