<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Translation;

/** A thing's words, together: translators get them as one piece of work. Since version 42. */
final readonly class WordList
{
    /** @var array<string, Word> by key, those that say something */
    public array $words;

    /** @param string $title what the owner and translators see the thing as, such as the service's name */
    public function __construct(public string $title, Word ...$words)
    {
        $byKey = [];
        foreach ($words as $word) {
            if (isset($byKey[$word->key])) {
                throw new \InvalidArgumentException(\sprintf('Two words of "%s" have the key "%s".', $title, $word->key));
            }
            $byKey[$word->key] = $word;
        }
        $this->words = array_filter($byKey, static fn(Word $word): bool => trim($word->text) !== '');
    }
}
