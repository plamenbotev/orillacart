<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * The words a browser script of an extension marks for translation (design 57), as its frame's `orillacart.__('…')`,
 * `orillacart._x('…', 'context')` and `orillacart._n('…', '…', count)` have them: written in the call, as in a script
 * of the shop's language, since nothing could list others.
 */
final class BrowserWords
{
    private const string TEXT = '\'(?:[^\'\\\\\n]|\\\\.)*+\'|"(?:[^"\\\\\n]|\\\\.)*+"|`(?:[^`\\\\$]|\\\\.)*+`';

    /** The most an extension's scripts mark: each is looked up as a page with its frame shows. */
    public const int MOST = 2000;
    /** Of them those with a plural, which are looked up for every count. */
    public const int MOST_PLURALS = 100;

    /**
     * @return list<array{text: string, plural: ?string, context: string, line: int}>
     */
    public static function of(string $code): array
    {
        if (!str_contains($code, 'orillacart')) {
            return [];
        }
        preg_match_all('/\borillacart\s*\.\s*(__|_x|_n)\s*\(\s*(' . self::TEXT . ')\s*(?:,\s*(' . self::TEXT . ')\s*)?(?=[,)])/s', $code, $calls, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE | \PREG_UNMATCHED_AS_NULL);
        $words = [];
        $line = 1;
        $counted = 0;
        foreach ($calls as $call) {
            $line += substr_count($code, "\n", $counted, $call[0][1] - $counted);
            $counted = $call[0][1];
            $second = isset($call[3][0]) ? self::read($call[3][0]) : null;
            $kind = $call[1][0];
            if ($kind !== '__' && $second === null) {
                continue;
            }
            $words[] = [
                'text' => self::read((string) $call[2][0]),
                'plural' => $kind === '_n' ? $second : null,
                'context' => $kind === '_x' ? (string) $second : '',
                'line' => $line,
            ];
        }

        return $words;
    }

    /**
     * Why the scripts mark more words than are looked up, and the first script past the most; null when they do not.
     *
     * @param array<string, string> $scripts path → content
     *
     * @return array{file: string, line: int, message: string}|null
     */
    public static function tooMany(array $scripts): ?array
    {
        $words = [];
        $plurals = 0;
        foreach ($scripts as $path => $code) {
            foreach (self::of($code) as ['text' => $text, 'plural' => $plural, 'context' => $context, 'line' => $line]) {
                $key = $context . "\x04" . $text . "\0" . $plural;
                if (isset($words[$key])) {
                    continue;
                }
                $words[$key] = true;
                $plurals += $plural === null ? 0 : 1;
                if (\count($words) > self::MOST || $plurals > self::MOST_PLURALS) {
                    return ['file' => $path, 'line' => $line, 'message' => \sprintf('The browser scripts of an extension mark at most %d words to translate, %d of them with a plural', self::MOST, self::MOST_PLURALS)];
                }
            }
        }

        return null;
    }

    /** What a text written in JavaScript says. */
    private static function read(string $written): string
    {
        return (string) preg_replace_callback('/\\\\(?:u\{([0-9a-fA-F]{1,6})\}|u([0-9a-fA-F]{4})|x([0-9a-fA-F]{2})|(.))/s', static function (array $escape): string {
            $code = $escape[1] . ($escape[2] ?? '') . ($escape[3] ?? '');
            if ($code !== '') {
                return (string) mb_chr((int) hexdec($code), 'UTF-8');
            }

            return ['n' => "\n", 't' => "\t", 'r' => "\r", "\n" => ''][$escape[4] ?? ''] ?? ($escape[4] ?? '');
        }, substr($written, 1, -1));
    }
}
