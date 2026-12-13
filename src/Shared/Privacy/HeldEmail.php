<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Privacy;

/**
 * Whether a stored text holds a person's email: the address whole, in any case, as it was written, as JSON writes
 * it (`josé@x.com`, `a\/b@x.com`) or as a URL does (`ann%2Bshop%40x.com`). Whole, because `ann@x.com` is
 * inside `joann@x.com` and `ann@x.com.au`, and what is forgotten for one person must not take another's.
 */
final class HeldEmail
{
    /**
     * LIKE patterns, lower case, that every text holding the email in one of its forms matches: the longest run
     * of plain letters and digits of its name and of its domain, which no form writes differently. They choose
     * the rows worth reading; in() decides.
     *
     * @return list<string>
     */
    public static function likes(string $email): array
    {
        $email = mb_strtolower(trim($email));
        $at = strrpos($email, '@');
        $likes = [];
        foreach ($at === false ? [$email] : [substr($email, 0, $at), substr($email, $at + 1)] as $part) {
            preg_match_all('/[a-z0-9]+/', $part, $runs);
            $longest = '';
            foreach ($runs[0] as $run) {
                $longest = \strlen($run) > \strlen($longest) ? $run : $longest;
            }
            if ($longest !== '') {
                $likes[] = '%' . $longest . '%';
            }
        }

        return $likes;
    }

    public static function in(string $text, string $email): bool
    {
        $email = trim($email);
        if ($email === '' || $text === '') {
            return false;
        }
        // What may stand next to an address without being part of it: anything but the characters it is made of.
        $pattern = '/(?<![\p{L}\p{N}._%+\-])' . preg_quote($email, '/') . '(?![\p{L}\p{N}_%+\-]|\.[\p{L}\p{N}])/iu';
        $once = self::unescaped($text);
        // JSON inside JSON (a body an extension sent, kept in a recording) is escaped twice.
        $readings = [$text, $once, self::unescaped($once)];
        foreach ($readings as $reading) {
            $readings[] = rawurldecode($reading);
        }
        foreach (array_unique($readings) as $reading) {
            if (preg_match($pattern, mb_scrub($reading, 'UTF-8')) === 1) {
                return true;
            }
        }

        return false;
    }

    /** The text with what JSON escapes written out: `é` as é, `\/` as /. */
    private static function unescaped(string $text): string
    {
        if (!str_contains($text, '\\')) {
            return $text;
        }
        // Left to right, as JSON reads them: `\\` is one backslash and not the start of the next escape.
        return preg_replace_callback('/\\\\((?:u[dD][89abAB][0-9a-fA-F]{2}\\\\)?u[0-9a-fA-F]{4}|.)/su', static function (array $match): string {
            if ($match[1] === '\\' || $match[1] === '/' || $match[1] === '"') {
                return $match[1];
            }
            $decoded = $match[1][0] === 'u' ? json_decode('"' . $match[0] . '"') : null;

            return \is_string($decoded) ? $decoded : $match[0];
        }, $text) ?? $text;
    }
}
