<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/** Codes nobody can guess, for people to type: of letters and digits that cannot be mistaken for one another. */
final readonly class ReadableCode
{
    public const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function random(int $length): string
    {
        $code = '';
        for ($i = 0; $i < $length; ++$i) {
            $code .= self::ALPHABET[random_int(0, \strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
