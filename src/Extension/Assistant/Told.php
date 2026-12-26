<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Assistant;

/**
 * What a question to the owner is made of (Tool, DescribesCalls): text the shop did not write, and a file sent with
 * the call.
 */
final class Told
{
    /**
     * Somebody's words on one line: line breaks, tabs and invisible characters become spaces, so a name cannot start a
     * line that reads as the shop's.
     *
     * @param int|null $most a longer text is cut there, and says how long it is; null tells all of it
     */
    public static function line(string $text, ?int $most = null): string
    {
        $line = trim((string) preg_replace('/[\s\p{Cc}\p{Cf}\p{Zl}\p{Zp}]+/u', ' ', mb_scrub($text)));

        return $most === null || mb_strlen($line) <= $most ? $line : mb_substr($line, 0, $most) . '… (' . mb_strlen($line) . ' characters)';
    }

    /** What a call's file_base64 holds, read as the call reads it; null when it is not base64, or empty. */
    public static function file(string $base64): ?string
    {
        $contents = base64_decode((string) preg_replace('/\s+/', '', $base64), true);

        return $contents === false || $contents === '' ? null : $contents;
    }
}
