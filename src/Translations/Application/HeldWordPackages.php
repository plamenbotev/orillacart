<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application;

use OrillaCart\Extension\Translation\HoldsWords;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\Dto\TranslationPackage;

/**
 * An add-on's things for the translation service, a package each. A service's package has one string per word, so a
 * plural is two: the one and the many; a language with more forms is completed in the shop.
 */
final readonly class HeldWordPackages implements TranslationPackageSource, PagesItsIds
{
    public function __construct(private HoldsWords $holder) {}

    public function kind(): string
    {
        return WordLists::type($this->holder);
    }

    public function title(): string
    {
        return $this->holder->label();
    }

    public function package(int $id): ?TranslationPackage
    {
        $list = $this->holder->words($id);
        if ($list === null) {
            return null;
        }
        $strings = [];
        foreach ($list->words as $word) {
            $string = fn(string $text, Text $label, int $form = 0): PackageString => new PackageString($this->kind(), $id, WordLists::field($word->key, $form), $text, $label, $word->multiline);
            if ($word->plural === null) {
                $strings[] = $string($word->text, Text::of('%s', $word->label));
                continue;
            }
            $strings[] = $string($word->text, Text::of('%s: one', $word->label));
            $strings[] = $string($word->plural, Text::of('%s: many', $word->label), 1);
        }

        return TranslationPackage::of($this->kind(), $id, $list->title, $strings);
    }

    public function ids(): iterable
    {
        $after = 0;
        do {
            $ids = $this->idsAfter($after, TranslationPackages::PAGE);
            yield from $ids;
            $after = $ids[\count($ids) - 1] ?? 0;
        } while (\count($ids) === TranslationPackages::PAGE);
    }

    public function idsAfter(int $after, int $limit): array
    {
        return $this->holder->ids($after, $limit);
    }
}
