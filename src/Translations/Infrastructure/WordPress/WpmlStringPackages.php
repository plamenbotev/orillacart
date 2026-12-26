<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Infrastructure\WordPress;

use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\Dto\TranslationPackage;
use OrillaCart\Translations\Application\TranslationService;

/**
 * WPML's string packages (https://wpml.org/documentation/support/string-package-translation/), with WPML String
 * Translation: each object's words are a package of its kind, which WPML's translation management sends to
 * translators and services; what they finish is read back through wpml_translate_string, in each language.
 * A string is named by a hash of its field, so renaming its title or its words keeps it the same string.
 */
final readonly class WpmlStringPackages implements TranslationService
{
    /** WPML's ICL_TM_COMPLETE: a translation done. */
    private const int COMPLETE = 10;

    public function __construct(
        private ContentLanguages $languages,
        private Translations $words,
    ) {}

    public function active(): bool
    {
        return \defined('WPML_ST_VERSION') && $this->languages->multilingual();
    }

    public function register(TranslationPackage $package, string $kindTitle): void
    {
        $wpml = self::package($package->kind, $package->id, $kindTitle, $package->title);
        do_action('wpml_start_string_package_registration', $wpml);
        foreach ($package->strings as $string) {
            do_action('wpml_register_string', $string->value, self::name($string), $wpml, $this->words->text($string->title), $string->multiline ? 'AREA' : 'LINE');
        }
        do_action('wpml_delete_unused_package_strings', $wpml);
    }

    public function remove(string $kind, int $id, string $kindTitle): void
    {
        do_action('wpml_delete_package', self::package($kind, $id, $kindTitle)['name'], $kindTitle);
    }

    public function translated(TranslationPackage $package, string $kindTitle): array
    {
        $wpml = self::package($package->kind, $package->id, $kindTitle, $package->title);
        $current = apply_filters('wpml_current_language', null);
        $default = $this->languages->default()?->code;
        $found = [];
        try {
            foreach ($this->languages->languages() as $language) {
                if ($language->code === $default) {
                    continue;
                }
                do_action('wpml_switch_language', $language->code);
                foreach ($package->strings as $string) {
                    $translation = apply_filters('wpml_translate_string', $string->value, self::name($string), $wpml);
                    // WPML answers the string itself where it has no translation; a finished translation that is
                    // the word itself (a brand's name, say) is one all the same, which its string's status tells.
                    if (\is_string($translation) && trim($translation) !== '' && ($translation !== $string->value || $this->finished($package, $string, $language->code, $kindTitle))) {
                        $found[$string->key()][$language->locale] = $translation;
                    }
                }
            }
        } finally {
            do_action('wpml_switch_language', \is_string($current) ? $current : null);
        }

        return $found;
    }

    /**
     * Through WPML String Translation's functions: the package's string by its context (the kind's slug and the
     * package's name, as WPML makes it) and name, translated and marked complete.
     */
    public function translate(TranslationPackage $package, PackageString $string, string $locale, string $value, string $kindTitle): void
    {
        $language = $this->languages->forLocale($locale);
        if ($language === null || !\function_exists('icl_add_string_translation')) {
            return;
        }
        $id = self::stringId($package, $string, $kindTitle);
        if ($id > 0) {
            icl_add_string_translation($id, $language->code, $value, self::COMPLETE);
        }
    }

    /** Whether WPML holds a finished translation of the string in the language, whatever its words. */
    private function finished(TranslationPackage $package, PackageString $string, string $code, string $kindTitle): bool
    {
        if (!\function_exists('icl_get_string_translations_by_id')) {
            return false;
        }
        $id = self::stringId($package, $string, $kindTitle);
        $translations = $id > 0 ? icl_get_string_translations_by_id($id) : [];
        $status = \is_array($translations[$code] ?? null) ? ($translations[$code]['status'] ?? null) : null;

        return is_numeric($status) && (int) $status === self::COMPLETE;
    }

    /** WPML's id of the package's string, by its context (the kind's slug and the package's name) and name; 0 for none. */
    private static function stringId(TranslationPackage $package, PackageString $string, string $kindTitle): int
    {
        if (!\function_exists('icl_get_string_id')) {
            return 0;
        }
        $context = sanitize_title($kindTitle) . '-' . self::package($package->kind, $package->id, $kindTitle)['name'];
        // WPML answers 0 or null for a string it does not have.
        return max(0, icl_get_string_id($string->value, $context, self::name($string)));
    }

    /**
     * @return array{kind: string, name: string, title: string}
     */
    private static function package(string $kind, int $id, string $kindTitle, string $title = ''): array
    {
        return ['kind' => $kindTitle, 'name' => $kind . '-' . $id, 'title' => $title];
    }

    /**
     * The shop's object a WPML package is the words of: its kind and id, as package() names it; null for a package
     * that is not the shop's, or is gone.
     *
     * @return array{string, int}|null
     */
    public static function ofPackage(int $wpmlId): ?array
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            return null;
        }
        $name = $wpdb->get_var($wpdb->prepare('SELECT name FROM %i WHERE ID = %d', $wpdb->prefix . 'icl_string_packages', $wpmlId));

        return \is_string($name) && preg_match('/^([a-z0-9_]+)-(\d+)$/D', $name, $match) === 1 ? [$match[1], (int) $match[2]] : null;
    }

    private static function name(PackageString $string): string
    {
        return md5($string->key());
    }
}
