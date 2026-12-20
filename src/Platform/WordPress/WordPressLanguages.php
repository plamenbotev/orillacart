<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Shared\Lifecycle\Languages;

/**
 * WordPress's locales: the visitor's (a logged-in user's profile language, or the site's), and switch_to_locale
 * for a while, which loads the plugin's and WordPress's translations of that language. While it runs, the locale
 * is the visitor's also where WordPress has no files for it and switch_to_locale refuses it: the shop's own
 * translations and email templates (design 51) do not need WordPress's.
 */
final readonly class WordPressLanguages implements Languages
{
    public function current(): string
    {
        return determine_locale();
    }

    /**
     * The site's, also while switch_to_locale() holds another: WordPress then answers get_locale() with the locale
     * switched to (its switcher filters it), which is asked here without that filter (PLAN 1160).
     */
    public function site(): string
    {
        $switcher = $GLOBALS['wp_locale_switcher'] ?? null;
        if (!$switcher instanceof \WP_Locale_Switcher || !$switcher->is_switched()) {
            return get_locale();
        }
        $filter = [$switcher, 'filter_locale'];
        $priority = has_filter('locale', $filter);
        if (!\is_int($priority)) {
            return get_locale();
        }
        remove_filter('locale', $filter, $priority);
        try {
            return get_locale();
        } finally {
            add_filter('locale', $filter, $priority);
        }
    }

    public function in(?string $locale, \Closure $work): mixed
    {
        $locale ??= $this->site();
        // The switch before the filter: switch_to_locale() does nothing when determine_locale() already answers
        // the locale, which the filter makes it do. A filter of its own, so that a switch inside this one comes
        // before it and is undone alone.
        $switched = switch_to_locale($locale);
        $current = static fn(): string => $locale;
        add_filter('pre_determine_locale', $current);
        try {
            return $work();
        } finally {
            remove_filter('pre_determine_locale', $current);
            if ($switched) {
                restore_previous_locale();
            }
        }
    }
}
