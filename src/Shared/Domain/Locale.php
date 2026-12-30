<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/** A language as WordPress names one, such as "de", "de_DE" or "de_DE_formal": the name finds files, so nothing else passes. */
final readonly class Locale
{
    public static function isOne(string $locale): bool
    {
        return preg_match('/^[A-Za-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2}$/D', $locale) === 1;
    }

    /**
     * The language an add-on named.
     *
     * @throws \InvalidArgumentException for a text that is none
     */
    public static function asked(string $locale): string
    {
        return self::isOne($locale) ? $locale : throw new \InvalidArgumentException(\sprintf('"%s" is not a language: name it as WordPress does, such as "de_DE".', $locale));
    }
}
