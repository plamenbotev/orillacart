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

    private const array SPACES = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => ' ', 'f' => ' '];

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
        $pattern = '/(?<![\p{L}\p{N}._%+\-])(?:(?<![\p{L}\p{N}]\')|(?=(?:' . $quoted . ')\'))(?:' . $quoted . ')(?![\p{L}\p{N}_%+\-]|\.[\p{L}\p{N}])/iu';
        $once = self::unescaped($text);
        // JSON inside JSON (a body an extension sent, kept in a recording) is escaped twice.
        $twice = self::unescaped($once);
        $readings = [$text, $once, $twice, self::unescaped($twice)];
        foreach ($readings as $reading) {
            // As a URL writes it, once or twice over; as HTML does; as a mail's body does (=40 for @).
            $decoded = rawurldecode($reading);
            array_push($readings, $decoded, rawurldecode($decoded), html_entity_decode($reading, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            if (str_contains($reading, '=40')) {
                $readings[] = quoted_printable_decode($reading);
            }
            // As a form's body does, where a + is a space: only where the @ is written as a form writes it, so
            // the + of an address written plainly (mary+ann@x.com is not ann@x.com) stays what it is.
            // Field by field: one that writes its @ plainly was not written by a form, whatever the others are.
            if (stripos($reading, '%40') !== false) {
                $readings[] = implode('&', array_map(static fn(string $field): string => stripos($field, '%40') !== false && !str_contains($field, '@') ? urldecode($field) : $field, explode('&', $reading)));
            }
        }
        foreach (array_unique($readings) as $reading) {
            // An apostrophe within a name, however it was written (&#039; &#x27; &apos; \' ''), is one.
            $reading = preg_replace('/(?<=[\p{L}\p{N}])(?:&(?:\#0*39|\#[xX]0*27|apos);|\\\\\'|\'\')(?=[\p{L}\p{N}])/u', '\'', mb_scrub($reading, 'UTF-8')) ?? $reading;
            if (preg_match($pattern, $reading) === 1) {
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
            // A line break or a tab before the address is no letter of it: "Contact:\nann@x.com".
            if (isset(self::SPACES[$match[1]])) {
                return self::SPACES[$match[1]];
            }
            $decoded = $match[1][0] === 'u' ? json_decode('"' . $match[0] . '"') : null;

            return \is_string($decoded) ? $decoded : $match[0];
        }, $text) ?? $text;
    }
}
