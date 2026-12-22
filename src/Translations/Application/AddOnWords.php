<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Extension\Translation\Language;
use OrillaCart\Extension\Translation\Words;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Translations\Application\Dto\HeldWord;
use OrillaCart\Translations\Application\Dto\WordLanguage;

/** One holder's words as its add-on uses them (WordLists). */
final readonly class AddOnWords implements Words
{
    public function __construct(private WordLists $lists, private HoldsWords $holder, private Translations $messages) {}

    public function text(int $id, string $key): ?string
    {
        return $this->lists->shown($this->holder, $id, $key);
    }

    public function plural(int $id, string $key, int $count): ?string
    {
        return $this->lists->shown($this->holder, $id, $key, $count);
    }

    public function languages(): array
    {
        return array_map(static fn(WordLanguage $language): Language => new Language($language->locale, $language->name, $language->forms), $this->lists->languages());
    }

    public function translations(int $id): array
    {
        try {
            return array_map(static fn(HeldWord $word): array => $word->translations, array_column($this->lists->show($this->holder, $id)->words, null, 'key'));
        } catch (NotFound) {
            return [];
        }
    }

    public function save(int $id, array $translations): void
    {
        try {
            $this->lists->save($this->holder, $id, $translations);
        } catch (RuleViolation $e) {
            throw new Refused($this->messages->text($e->text), $e instanceof NotFound ? 404 : 422);
        }
    }

    public function changed(int $id): void
    {
        $this->lists->changed($this->holder, $id);
    }

    public function forget(int $id): void
    {
        $this->lists->forget($this->holder, $id);
    }
}
