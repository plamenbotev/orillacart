<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Setting;
use OrillaCart\Packages\Application\Dto\ExtensionWord;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Translations\Application\ContentTranslations;

/**
 * An extension's words in the language the shop shows (design 57): its own translation from the translations
 * table, else the plugin's for the same words (`__("Free shipping")`), else the words as written. What its
 * scripts' `__`, `_x`, `_n` and `_nx` call, its templates' too, and the adapters for what it declares.
 */
final readonly class ExtensionTranslations
{
    public function __construct(
        private ExtensionWordHolder $words,
        private SiteWords $site,
    ) {}

    public function word(string $extension, string $text, string $context = ''): string
    {
        if ($text === '') {
            return '';
        }
        $id = $this->words->idOf($extension);

        return ($id === 0 ? null : $this->words->kept()->text($id, ExtensionWord::keyOf($text, null, $context))) ?? $this->site->word($text, $context);
    }

    /** The form the count takes in the language shown; a form not translated takes the nearest filled one before it. */
    public function plural(string $extension, string $single, string $plural, int $count, string $context = ''): string
    {
        $id = $this->words->idOf($extension);

        return ($id === 0 ? null : $this->words->kept()->plural($id, ExtensionWord::keyOf($single, $plural, $context), $count)) ?? $this->site->plural($single, $plural, $count, $context);
    }

    /**
     * The settings an extension declares, their labels, help and choices in the language shown.
     *
     * @return list<Setting>
     */
    public function settings(string $extension, Setting ...$settings): array
    {
        return array_map(fn(Setting $setting): Setting => new Setting(
            $setting->key,
            $this->word($extension, $setting->label),
            $setting->type,
            $setting->required,
            $this->word($extension, $setting->help),
            array_map(fn(string $label): string => $this->word($extension, $label), $setting->choices),
            $setting->goesWith,
        ), array_values($settings));
    }

    /** The locale words are shown in now: "de_DE". */
    public function locale(): string
    {
        return $this->site->locale();
    }
}
