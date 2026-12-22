<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\SiteWords;
use OrillaCartExtensions\Scripting\Domain\Refusal;

/** WordPress's gettext, in the text domain the plugin's words are in. */
final readonly class WordPressSiteWords implements SiteWords
{
    public function locale(): string
    {
        return determine_locale();
    }

    public function text(string $english, array $values = []): string
    {
        return Refusal::filled($this->word($english), $values);
    }

    // phpcs:disable WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.NonSingularStringLiteralContext, WordPress.WP.I18n.NonSingularStringLiteralSingle, WordPress.WP.I18n.NonSingularStringLiteralPlural -- words found at run time
    public function word(string $text, string $context = ''): string
    {
        return match (true) {
            // WordPress answers the empty text with the translations' own header.
            $text === '' => '',
            $context === '' => __($text, 'orillacart-extensions'),
            default => _x($text, $context, 'orillacart-extensions'),
        };
    }

    public function plural(string $single, string $plural, int $count, string $context = ''): string
    {
        return $context === '' ? _n($single, $plural, $count, 'orillacart-extensions') : _nx($single, $plural, $count, $context, 'orillacart-extensions');
    }
    // phpcs:enable
}
