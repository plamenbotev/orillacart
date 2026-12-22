<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Extension\Translation\Word;
use OrillaCart\Extension\Translation\WordList;
use OrillaCart\Extension\Translation\Words;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\I18n\PluralForms;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\Dto\ContentLanguageView;
use OrillaCart\Translations\Application\Dto\HeldThing;
use OrillaCart\Translations\Application\Dto\HeldThings;
use OrillaCart\Translations\Application\Dto\HeldWord;
use OrillaCart\Translations\Application\Dto\HeldWordList;
use OrillaCart\Translations\Application\Dto\WordHolder;
use OrillaCart\Translations\Application\Dto\WordLanguage;
use OrillaCart\Translations\Domain\TranslationRuleViolation;

/**
 * The words add-ons hold for the owner to translate (design 84, PLAN 1313): each word's forms in the translations table,
 * under the holder's name; read in the language shown, saved word by word, and given to the site's translation service.
 */
final class WordLists
{
    /** Before a holder's name in the translations table and among the service's packages: never a name of the shop's own. */
    public const string PREFIX = 'addon_';
    /** The translations table's field of a word's first form; `word.<key>-<n>` holds its others. */
    public const string FIELD = 'word.';
    /** The longest translation of one form. */
    public const int LONGEST = 5000;
    /** The things listed at once. */
    public const int PAGE = 50;
    /** The most forms a language has (Arabic's): a plural's fields go up to it. */
    private const int MOST_FORMS = 6;

    /** @var array<string, array<string, array<int, array<string, string>>>> by holder, locale, thing and field, once a request */
    private array $read = [];

    public function __construct(
        private readonly ContentTranslations $translations,
        private readonly TranslationPackages $service,
        private readonly Transactions $transactions,
        private readonly OnceKept $onceKept,
        private readonly Translations $messages,
        private readonly InstalledExtensions $extensions,
    ) {}

    /** The holder's words, as the add-on uses them. */
    public function open(HoldsWords $holder): Words
    {
        return new AddOnWords($this, $holder, $this->messages);
    }

    public static function type(HoldsWords $holder): string
    {
        return self::PREFIX . $holder->name();
    }

    public static function field(string $key, int $form = 0): string
    {
        return self::FIELD . $key . ($form === 0 ? '' : '-' . $form);
    }

    /**
     * What the shop's own screen translates: the holders without a screen of their own.
     *
     * @return list<WordHolder>
     */
    public function holders(): array
    {
        $holders = [];
        foreach ($this->extensions->heldWords() as $held) {
            if (!$held->ownScreen) {
                $holders[] = new WordHolder($held->holder->name(), $held->holder->label());
            }
        }

        return $holders;
    }

    /** One of holders(), by its name. */
    public function holder(string $name): HoldsWords
    {
        foreach ($this->extensions->heldWords() as $held) {
            if (!$held->ownScreen && $held->holder->name() === $name) {
                return $held->holder;
            }
        }

        throw new NotFound('No active add-on holds words called "%s".', 'orillacart_word_holder', values: [$name]);
    }

    /** A page of the holder's things that have words. */
    public function things(HoldsWords $holder, int $after): HeldThings
    {
        $ids = $holder->ids($after, self::PAGE);
        $things = [];
        foreach ($ids as $id) {
            $list = $holder->words($id);
            if ($list !== null && $list->words !== []) {
                $things[] = new HeldThing($id, $list->title);
            }
        }

        return new HeldThings($things, \count($ids) < self::PAGE ? null : $ids[\count($ids) - 1]);
    }

    public function show(HoldsWords $holder, int $id): HeldWordList
    {
        $list = $this->list($holder, $id);
        $stored = $this->stored($holder, $id);
        $languages = $this->languages();

        return new HeldWordList($list->title, $languages, array_map(
            static fn(Word $word): HeldWord => new HeldWord($word->key, $word->text, $word->plural, $word->label, $word->multiline, self::forms($word, $stored, $languages)),
            array_values($list->words),
        ));
    }

    /**
     * Saves the translations given, by word and locale; a word or language left out keeps what it had, an empty form
     * removes it, and a language the site does not have is left out.
     *
     * @param array<string, array<string, list<string>|string>> $given
     *
     * @throws TranslationRuleViolation for a word there is not, one too long, or more forms than the language has
     */
    public function save(HoldsWords $holder, int $id, array $given): void
    {
        $words = $this->list($holder, $id)->words;
        $stored = $this->stored($holder, $id);
        $names = [];
        $most = [];
        foreach ($this->languages() as $language) {
            $names[$language->locale] = $language->name;
            $most[$language->locale] = $language->forms;
        }
        $fields = [];
        foreach ($given as $key => $byLocale) {
            $word = $words[$key] ?? throw new TranslationRuleViolation('There is no word "%s" to translate.', 'orillacart_translation_word', values: [$key]);
            $mostFields = $word->plural === null ? 1 : self::MOST_FORMS;
            for ($form = 0; $form < $mostFields; ++$form) {
                $fields[self::field($word->key, $form)] = $stored[self::field($word->key, $form)] ?? [];
            }
            foreach ($byLocale as $locale => $forms) {
                if (!isset($most[$locale])) {
                    continue;
                }
                $forms = \is_string($forms) ? [$forms] : $forms;
                $may = $word->plural === null ? 1 : $most[$locale];
                if (\count($forms) > $may) {
                    throw new TranslationRuleViolation('"%1$s" has %2$d forms in %3$s, not %4$d.', 'orillacart_translation_forms', values: [$word->text, $may, $names[$locale], \count($forms)]);
                }
                for ($form = 0; $form < $mostFields; ++$form) {
                    $fields[self::field($word->key, $form)][$locale] = $forms[$form] ?? '';
                }
            }
        }
        if ($fields === []) {
            return;
        }
        $type = self::type($holder);
        $checked = $this->translations->check($type, $fields);
        $this->transactions->run(fn() => $this->translations->write($type, $id, $checked));
        $this->changed($holder, $id);
    }

    /** The translation service gets the thing's words as they are now, once what is being saved is. */
    public function changed(HoldsWords $holder, int $id): void
    {
        $this->read = [];
        $this->onceKept->defer(fn() => $this->service->changed(self::type($holder), $id));
    }

    public function forget(HoldsWords $holder, int $id): void
    {
        $this->read = [];
        $this->transactions->run(fn() => $this->translations->forget(self::type($holder), [$id]));
        $this->onceKept->defer(fn() => $this->service->removed(self::type($holder), $id));
    }

    /** The word's form in the language shown, or the filled one before it; null when the add-on's own is shown. */
    public function shown(HoldsWords $holder, int $id, string $key, ?int $count = null): ?string
    {
        $locale = $this->translations->shownLocale();
        if ($locale === null) {
            return null;
        }
        $type = self::type($holder);
        $fields = $this->read[$type][$locale][$id] ??= $this->translations->shown($type, [$id], $locale)[$id] ?? [];
        for ($form = $count === null ? 0 : PluralForms::index($locale, $count); $form >= 0; --$form) {
            $found = $fields[self::field($key, $form)] ?? '';
            if ($found !== '') {
                return $found;
            }
        }

        return null;
    }

    /**
     * The languages to translate into, with how many plural forms each has.
     *
     * @return list<WordLanguage>
     */
    public function languages(): array
    {
        return array_values(array_map(
            static fn(ContentLanguageView $language): WordLanguage => new WordLanguage($language->locale, $language->name, PluralForms::count($language->locale)),
            array_filter($this->translations->languages(), static fn(ContentLanguageView $language): bool => !$language->default),
        ));
    }

    private function list(HoldsWords $holder, int $id): WordList
    {
        return $holder->words($id) ?? throw new NotFound('There is nothing with the id %d to translate.', 'orillacart_translation_thing', values: [$id]);
    }

    /** @return array<string, array<string, string>> by field and locale */
    private function stored(HoldsWords $holder, int $id): array
    {
        return $this->translations->of(self::type($holder), [$id])[$id] ?? [];
    }

    /**
     * @param array<string, array<string, string>> $stored    by field and locale
     * @param list<WordLanguage>                   $languages
     *
     * @return array<string, list<string>> as many forms as each language has for a plural, one otherwise
     */
    private static function forms(Word $word, array $stored, array $languages): array
    {
        $forms = [];
        foreach ($languages as $language) {
            $count = $word->plural === null ? 1 : $language->forms;
            for ($form = 0; $form < $count; ++$form) {
                $forms[$language->locale][] = $stored[self::field($word->key, $form)][$language->locale] ?? '';
            }
        }

        return $forms;
    }
}
