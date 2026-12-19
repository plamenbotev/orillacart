<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

/**
 * How the names of categories, brands and tags are written as text (PLAN 1102): a category as its path, its names
 * from the top joined by " > " ("Lighting > Desk lamps"), and a products file's cell as its terms joined by " | ".
 * A name may hold any of the three characters these use: in text it is written \> , \| and \\ . A backslash before
 * any other character is itself. So every name goes out and comes back as it was, whatever it holds: a tag "A | B"
 * stays one tag.
 */
final class TermNames
{
    public const string LIST = ' | ';
    public const string PATH = ' > ';

    /** A name as text: its \, | and > written \\, \| and \>. */
    public static function escape(string $name): string
    {
        return strtr($name, ['\\' => '\\\\', '|' => '\\|', '>' => '\\>']);
    }

    /** The name a text writes: \\, \| and \> are \, | and >. */
    public static function unescape(string $text): string
    {
        return strtr($text, ['\\\\' => '\\', '\\|' => '|', '\\>' => '>']);
    }

    /**
     * A category's path from its names, from the top.
     *
     * @param list<string> $names
     */
    public static function path(array $names): string
    {
        return implode(self::PATH, array_map(self::escape(...), $names));
    }

    /**
     * The names a category's path holds, from the top; empty ones are left out.
     *
     * @return list<string>
     */
    public static function names(string $path): array
    {
        return array_map(self::unescape(...), self::split($path, '>'));
    }

    /**
     * A cell of names: each written as text.
     *
     * @param list<string> $names
     */
    public static function list(array $names): string
    {
        return implode(self::LIST, array_map(self::escape(...), $names));
    }

    /**
     * A cell of paths: they are text already.
     *
     * @param list<string> $paths
     */
    public static function paths(array $paths): string
    {
        return implode(self::LIST, $paths);
    }

    /**
     * The names a cell lists.
     *
     * @return list<string>
     */
    public static function listed(string $cell): array
    {
        return array_map(self::unescape(...), self::split($cell, '|'));
    }

    /**
     * The paths a cell lists, as text: each the path of one category.
     *
     * @return list<string>
     */
    public static function listedPaths(string $cell): array
    {
        return self::split($cell, '|');
    }

    /**
     * The text's pieces between the separators no backslash escapes, trimmed and still escaped; empty ones are
     * left out.
     *
     * @return list<string>
     */
    private static function split(string $text, string $separator): array
    {
        $pieces = [];
        $piece = '';
        $length = \strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $char = $text[$i];
            if ($char === '\\' && $i + 1 < $length && \in_array($text[$i + 1], ['\\', '|', '>'], true)) {
                $piece .= $char . $text[++$i];
                continue;
            }
            if ($char === $separator) {
                $pieces[] = $piece;
                $piece = '';
                continue;
            }
            $piece .= $char;
        }
        $pieces[] = $piece;

        return array_values(array_filter(array_map(trim(...), $pieces), static fn(string $piece): bool => $piece !== ''));
    }
}
