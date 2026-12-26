<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * Whether a stored text holds a person's email: the address whole, in any case, as it was written, as JSON writes
 * it (`josé@x.com`, `a\/b@x.com`), as a URL, a form, HTML, a mail body or base64 does, and any of these inside
 * another. Whole, because `ann@x.com` is inside `joann@x.com` and `ann@x.com.au`, and what is forgotten for one
 * person must not take another's.
 *
 * Since version 42.
 */
final class HeldEmail
{
    /**
     * How many readings of one text are tried, each decoded from another, and how many bytes of them: enough for forms
     * nested five deep, and for the largest text the shop keeps. One that has more was made to have them.
     */
    private const int READINGS = 256;
    private const int MOST_BYTES = 32_000_000;

    /**
     * An SQL condition that every row holding the email in one of its forms meets, over an expression of its text
     * in lower case, and its parameters; empty for no condition. They choose the rows worth reading; in() decides.
     * The longest run of plain letters and digits of its name and of its domain, which no form but base64 writes
     * differently; or the part of the address's base64 that is the same wherever in a text it begins, as given and
     * in lower case.
     *
     * @param string $text an SQL expression, lower case, of the row's text
     *
     * @return array{string, list<string>}
     */
    public static function where(string $text, string $email): array
    {
        $likes = self::likes($email);
        if ($likes === []) {
            return ['', []];
        }
        $groups = [implode(' AND ', array_fill(0, \count($likes), $text . ' LIKE ?'))];
        $values = $likes;
        foreach (array_unique([trim($email), mb_strtolower(trim($email))]) as $written) {
            foreach (self::base64Parts($written) as $part) {
                $groups[] = $text . ' LIKE ?';
                $values[] = '%' . addcslashes(strtolower($part), '%_\\') . '%';
            }
        }

        return ['((' . implode(') OR (', $groups) . '))', $values];
    }

    /**
     * What base64 writes of the text wherever in a longer one it begins: of the three ways it falls on base64's
     * groups of three bytes, the letters that hold its bits alone.
     *
     * @return list<string>
     */
    private static function base64Parts(string $text): array
    {
        $parts = [];
        foreach ([0, 1, 2] as $before) {
            $encoded = base64_encode(str_repeat("\0", $before) . $text);
            $from = [0, 2, 3][$before];
            $to = intdiv(($before + \strlen($text)) * 8, 6);
            if ($to - $from >= 4) {
                $parts[] = substr($encoded, $from, $to - $from);
            }
        }

        return $parts;
    }

    /** @return list<string> */
    private static function likes(string $email): array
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

    private const array SPACES = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => ' ', 'f' => ' '];

    /**
     * Whether the text holds the email, whole and in any form. One with more readings than are tried is taken to: what
     * nobody can read to its end cannot be said to be free of it, and an erasure errs towards forgetting.
     */
    public static function in(string $text, string $email): bool
    {
        $email = trim($email);
        if ($email === '' || $text === '') {
            return false;
        }
        // What may stand next to an address without being part of it: anything but the characters it is made of.
        // An apostrophe after a letter is part of a name (o'brien@x.com is not brien@x.com); after anything else
        // it is a quote. The rarer signs a name may hold (/ = & ? # ! *) stand before an address far more often
        // than in one ("email=ann@x.com"), and are read as standing before it: an erasure errs towards forgetting.
        // The address as it may be written besides: composed or not (é as one sign or two), its domain in its own
        // letters or as the wire carries it (müller.example, xn--mller-kva.example).
        $written = [$email];
        if (!mb_check_encoding($email, 'UTF-8')) {
            // Not text the patterns can read: found as its bytes are, anywhere. An erasure errs towards forgetting.
            return str_contains($text, $email) || str_contains(rawurldecode($text), $email);
        }
        foreach ([\Normalizer::FORM_C, \Normalizer::FORM_D] as $form) {
            $normal = \Normalizer::normalize($email, $form);
            if (\is_string($normal)) {
                $written[] = $normal;
            }
        }
        $at = strrpos($email, '@');
        if ($at !== false) {
            foreach ([idn_to_ascii(substr($email, $at + 1)), idn_to_utf8(substr($email, $at + 1))] as $domain) {
                if (\is_string($domain) && $domain !== '') {
                    $written[] = substr($email, 0, $at + 1) . $domain;
                }
            }
        }
        $quoted = implode('|', array_map(static fn(string $one): string => preg_quote($one, '/'), array_unique($written)));
        // An apostrophe after a letter is a name's (o'brien), unless one closes the address too: then both are quotes.
        // A dot and a word in capitals after it starts a sentence (ann@x.com.Thanks), not more of the domain.
        $pattern = '/(?<![\p{L}\p{N}._%+\-])(?:(?<![\p{L}\p{N}]\')|(?=(?:' . $quoted . ')\'))(?:' . $quoted . ')(?![\p{L}\p{N}_%+\-]|\.(?!(?-i:\p{Lu}\p{Ll}))[\p{L}\p{N}])/iu';
        // Each reading decoded every way it may be written, and each of those again: JSON in a form's field in
        // JSON, base64 of JSON.
        $holds = static function (string $reading) use ($pattern): bool {
            // An apostrophe within a name, however it was written (&#039; &#x27; &apos; \' ''), is one.
            $reading = preg_replace('/(?<=[\p{L}\p{N}])(?:&(?:\#0*39|\#[xX]0*27|apos);|\\\\\'|\'\')(?=[\p{L}\p{N}])/u', '\'', mb_scrub($reading, 'UTF-8')) ?? $reading;

            return preg_match($pattern, $reading) === 1;
        };
        if ($holds($text)) {
            return true;
        }
        // Each is looked at as it is made, and only those not decoded yet are held.
        $waiting = [$text];
        $known = [hash('sha256', $text, true) => true];
        $bytes = 0;
        while ($waiting !== []) {
            foreach (self::decoded(array_pop($waiting)) as $decoded) {
                $hash = hash('sha256', $decoded, true);
                if (isset($known[$hash])) {
                    continue;
                }
                $bytes += \strlen($decoded);
                if ($holds($decoded) || \count($known) >= self::READINGS || $bytes > self::MOST_BYTES) {
                    return true;
                }
                $known[$hash] = true;
                $waiting[] = $decoded;
            }
        }

        return false;
    }

    /**
     * The text as each form that may have written it reads: JSON, a URL, HTML, a mail's body, a form's, base64.
     *
     * @return \Generator<string> one at a time, as each may be as long as the text
     */
    private static function decoded(string $text): \Generator
    {
        // JSON inside JSON (a body an extension sent, kept in a recording) is escaped twice, and read again.
        yield self::unescaped($text);
        yield rawurldecode($text);
        yield html_entity_decode($text, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        // As a mail's body does (=40 for @).
        if (str_contains($text, '=40')) {
            yield quoted_printable_decode($text);
        }
        // As a form's body does, where a + is a space: only where the @ is written as a form writes it, so the + of
        // an address written plainly (mary+ann@x.com is not ann@x.com) stays what it is. Field by field: one that
        // writes its @ plainly was not written by a form, whatever the others are.
        if (stripos($text, '%40') !== false) {
            yield implode('&', array_map(static fn(string $field): string => stripos($field, '%40') !== false && !str_contains($field, '@') ? urldecode($field) : $field, explode('&', $text)));
        }
        // Base64, plain or as URLs write it: each long run of its letters, read where it holds an @ or more to read.
        preg_match_all('/[A-Za-z0-9+\/_\-]{12,}={0,2}/', $text, $runs);
        foreach ($runs[0] as $run) {
            $bytes = base64_decode(strtr(rtrim($run, '='), '-_', '+/'), true);
            if (\is_string($bytes) && (str_contains($bytes, '@') || str_contains($bytes, '%40') || str_contains($bytes, '\\') || str_contains($bytes, '&#'))) {
                yield $bytes;
            }
        }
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
            // A line break or a tab before the address is no letter of it: "Contact:\nann@x.com".
            if (isset(self::SPACES[$match[1]])) {
                return self::SPACES[$match[1]];
            }
            $decoded = $match[1][0] === 'u' ? json_decode('"' . $match[0] . '"') : null;

            return \is_string($decoded) ? $decoded : $match[0];
        }, $text) ?? $text;
    }
}
