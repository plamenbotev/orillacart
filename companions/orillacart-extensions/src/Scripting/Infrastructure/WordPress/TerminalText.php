<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Infrastructure\WordPress;

/**
 * Somebody's words as a command prints them: an extension's names, code and errors come from whoever wrote it, and a
 * terminal takes a control character for a command of its own (it clears, moves, retitles, types).
 */
final class TerminalText
{
    /** The text with what is no sign to be read (controls, invisible marks) as a space; its line breaks and tabs stay. */
    public static function of(string $text): string
    {
        return (string) preg_replace('/[^\P{C}\n\t]/u', ' ', mb_scrub($text));
    }
}
