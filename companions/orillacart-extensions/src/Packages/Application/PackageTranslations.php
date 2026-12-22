<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Translation\Language;
use OrillaCart\Packages\Application\Dto\ExtensionWord;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageNotFound;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageRuleViolation;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\Dto\ContentLanguageView;
use OrillaCart\Translations\Application\TranslationPackages;

/**
 * An extension's words and their translations, for the Extensions screen, the assistant and an export (design
 * 57): each word with where it stands and its forms in each of the site's other languages; a save of some of
 * them, the others kept; and the translation service told.
 *
 * @phpstan-type Given array<string, array<string, list<string>|string>>
 * @phpstan-type Shown array{languages: list<array{locale: string, name: string, forms: int}>, words: list<array{key: string, text: string, plural: ?string, context: string, where: list<string>, translations: array<string, list<string>>}>}
 */
final readonly class PackageTranslations
{
    public function __construct(
        private PackageRepository $packages,
        private ExtensionWords $words,
        private ExtensionWordHolder $held,
    ) {}

    /** @return Shown */
    public function show(string $slug): array
    {
        $package = $this->get($slug);
        $kept = $this->held->kept();
        $translations = $kept->translations($package->id());

        return [
            'languages' => array_map(static fn(Language $language): array => ['locale' => $language->locale, 'name' => $language->name, 'forms' => $language->forms], $kept->languages()),
            'words' => array_map(static fn(ExtensionWord $word): array => [
                'key' => $word->key(),
                'text' => $word->text,
                'plural' => $word->plural,
                'context' => $word->context,
                'where' => $word->where,
                'translations' => $translations[$word->key()] ?? [],
            ], $this->words->of($package)),
        ];
    }

    /**
     * Saves the translations given, by word and language: a word's forms as a list (one for words without a
     * plural), or a string for its only form. A language left out keeps what it had; an empty form removes it.
     *
     * @param Given $given
     *
     * @return Shown
     *
     * @throws PackageRuleViolation for a word the extension does not have, or more forms than the language has
     */
    public function save(string $slug, array $given): array
    {
        $package = $this->get($slug);
        try {
            $this->held->kept()->save($package->id(), $given);
        } catch (Refused $e) {
            throw new PackageRuleViolation('%s', 'orillacart_extension_translation', $e, [$e->getMessage()]);
        }

        return $this->show($slug);
    }

    /**
     * What an export carries: the forms translated, by word and language.
     *
     * @return array<string, array<string, list<string>>>
     */
    public function export(Package $package): array
    {
        $export = [];
        foreach ($this->held->kept()->translations($package->id()) as $key => $byLocale) {
            foreach ($byLocale as $locale => $forms) {
                if (array_filter($forms, static fn(string $form): bool => $form !== '') !== []) {
                    $export[$key][$locale] = $forms;
                }
            }
        }

        return $export;
    }

    /**
     * An import's translations: those of the words the extension has, in the site's languages; the rest are left.
     *
     * @param Given $given
     */
    public function import(Package $package, array $given): void
    {
        if ($given === []) {
            return;
        }
        $has = $this->held->kept()->translations($package->id());
        $taken = [];
        foreach ($given as $key => $byLocale) {
            foreach ($byLocale as $locale => $forms) {
                $may = \count($has[$key][$locale] ?? []);
                if ($may > 0) {
                    $taken[$key][$locale] = \array_slice(\is_string($forms) ? [$forms] : $forms, 0, $may);
                }
            }
        }
        $this->held->kept()->save($package->id(), $taken);
    }

    public function forget(Package $package): void
    {
        $this->held->forget($package);
    }

    /** The extension's files changed: the translation service gets its words as they are now. */
    public function changed(Package $package): void
    {
        $this->held->kept()->changed($package->id());
    }

    /**
     * extension.json's translations as an import takes them: by word and locale, a string or a list of strings.
     *
     * @return array<string, array<string, list<string>|string>>
     */
    public static function given(mixed $given): array
    {
        $translations = [];
        foreach (\is_array($given) ? $given : [] as $key => $byLocale) {
            if (!\is_string($key) || !\is_array($byLocale)) {
                continue;
            }
            foreach ($byLocale as $locale => $forms) {
                if (!\is_string($locale)) {
                    continue;
                }
                if (\is_string($forms)) {
                    $translations[$key][$locale] = $forms;
                } elseif (\is_array($forms)) {
                    $translations[$key][$locale] = array_values(array_map(static fn(mixed $form): string => \is_string($form) ? $form : '', $forms));
                }
            }
        }

        return $translations;
    }

    private function get(string $slug): Package
    {
        return $this->packages->find($slug) ?? throw new PackageNotFound($slug);
    }
}
