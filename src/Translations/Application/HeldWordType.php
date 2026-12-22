<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

use OrillaCart\Extension\Translation\HoldsWords;

/** An add-on's things as a type of the translations table: each word's forms by its key. */
final readonly class HeldWordType implements TranslatableType
{
    public function __construct(private HoldsWords $holder) {}

    public function type(): string
    {
        return WordLists::type($this->holder);
    }

    public function fields(): array
    {
        return [WordLists::FIELD . '{key}' => WordLists::LONGEST];
    }
}
