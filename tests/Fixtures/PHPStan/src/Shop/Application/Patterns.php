<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\PHPStan\Shop\Application;

/** What WholePatternRuleTest reads: not loaded, only analysed. */
final class Patterns
{
    /** @return list<int|false> */
    public static function open(string $text): array
    {
        $pattern = '/^[a-z]+$/';

        return [
            preg_match($pattern, $text),
            preg_match('#^(?:a|b$)#i', $text),
            preg_match('/^\\\\$/u', $text),
            preg_match('/^' . preg_quote($text, '/') . '$/', $text),
        ];
    }

    /** @return list<int|false> */
    public static function whole(string $text): array
    {
        return [
            preg_match('/^[a-z]+\z/', $text),
            preg_match('/^[a-z]+$/D', $text),
            preg_match('/^[a-z]+$/m', $text),
            preg_match('/costs \$/', $text),
            preg_match('/a$b/', $text),
        ];
    }
}
