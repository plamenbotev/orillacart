<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `url` and `base64`: how text travels to a provider: in an address's query (an email with a `+` in it), a form,
 * or a header (HTTP Basic sign-in, "Basic " ~ base64.encode(id ~ ":" ~ secret)).
 */
final readonly class EncodingFunctions implements HostNamespace
{
    public function functions(): array
    {
        // Each only works a value out: none changes the shop or reaches outside it.
        return HostFunction::reading([
            new HostFunction('url.encode', static function (Context $c, mixed $text): string {
                $text = Ops::text($text);
                $c->makes(self::encodedLength($text));

                return $c->text(rawurlencode($text));
            }, 1, 1, 'url.encode(text): the text safe in a part of an address: a space as %20, & and + escaped'),
            new HostFunction('url.decode', static function (Context $c, mixed $text): string {
                $text = Ops::text($text);
                $c->makes(\strlen($text));

                return $c->text(rawurldecode($text));
            }, 1, 1, 'url.decode(text): the text an address part holds, its %xx decoded'),
            new HostFunction('url.query', static fn(Context $c, mixed $values): string => $c->text(self::query($values, $c->room())), 1, 1, 'url.query({ key: value, … }): the map as an address\'s query, without the "?": email=a%2Bb%40example.com&page=2; a list or map inside as key[]=… or key[name]=…'),
            new HostFunction('base64.encode', static function (Context $c, mixed $text, mixed $forUrls = false): string {
                $text = Ops::text($text);
                $c->makes(intdiv(\strlen($text) + 2, 3) * 4);
                $encoded = base64_encode($text);

                return $c->text(Ops::flag($forUrls ?? false, 'for_urls') ? rtrim(strtr($encoded, '+/', '-_'), '=') : $encoded);
            }, 1, 2, 'base64.encode(text, for_urls?): the text in base64, as HTTP Basic sign-in and many providers take it; for_urls true writes the URL-safe kind (- and _, no =)'),
            new HostFunction('base64.decode', static function (Context $c, mixed $text): string {
                $text = strtr(Ops::text($text), '-_', '+/');
                $c->makes(intdiv(\strlen($text) + 3, 4) * 3);
                $decoded = base64_decode(str_pad($text, \strlen($text) + (4 - \strlen($text) % 4) % 4, '='), true);
                if ($decoded === false) {
                    throw new ScriptError('The text is not base64');
                }

                return $c->text($decoded);
            }, 1, 1, 'base64.decode(text): what base64 text (either kind) holds; text that is not base64 is an error'),
        ]);
    }

    /**
     * An address with the query added: after its own query, if it has one.
     *
     * @param mixed $query a map of values, or null for none
     */
    public static function withQuery(string $url, mixed $query, int $room = Ops::ROOM): string
    {
        if ($query === null || $query === [] || $query instanceof EmptyMap) {
            return $url;
        }
        if (!\is_array($query)) {
            throw new ScriptError('The query is a map of values: { page: 2 }');
        }
        $fragment = '';
        if (($hash = strpos($url, '#')) !== false) {
            $fragment = substr($url, $hash);
            $url = substr($url, 0, $hash);
        }

        return $url . (str_contains($url, '?') ? '&' : '?') . self::query($query, $room) . $fragment;
    }

    /**
     * A map as a query or a form body: values as text (true as "true"), null left out, lists and maps inside as
     * key[]=… and key[name]=…, as PHP and most providers read them. Every value is written after its whole path of
     * keys, so a long key over many values makes many times what the map holds: what it makes is counted as the
     * map is walked, and nothing is written past the room.
     */
    public static function query(mixed $values, int $room = Ops::ROOM): string
    {
        if ($values instanceof EmptyMap) {
            return '';
        }
        if (!\is_array($values)) {
            throw new ScriptError('A query is a map of values: { page: 2 }');
        }
        $made = 0;

        return http_build_query(self::texts($values, 0, $room, $made, 0), '', '&', PHP_QUERY_RFC3986);
    }

    /** The bytes a text takes encoded in an address: three for each byte that is not a letter, a digit or -._~. */
    private static function encodedLength(string $text): int
    {
        return \strlen($text) + 2 * (int) preg_match_all('/[^A-Za-z0-9_.~-]/', $text);
    }

    /**
     * @param array<mixed> $values
     * @param int          $path   the bytes the keys before these take in the query, encoded: written again before each
     * @param int          $made   the bytes of the query so far, and the keys PHP holds while it writes deeper ones
     * @param int          $depth  how deep these values are
     *
     * @return array<mixed>
     */
    private static function texts(array $values, int $path, int $room, int &$made, int $depth): array
    {
        if ($depth >= Ops::DEPTH) {
            throw new ScriptError(\sprintf('A query nests at most %d levels', Ops::DEPTH));
        }
        Ops::walked(\count($values));
        $texts = [];
        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }
            // `key=` at the top, `path%5Bkey%5D=` inside, and the `&` after.
            $keyed = $path === 0 ? self::encodedLength((string) $key) : $path + 6 + self::encodedLength((string) $key);
            $value = Ops::items($value);
            if (\is_array($value) && $value !== []) {
                // PHP keeps the keys written so far while it writes the values under them.
                if (($made += $keyed) > $room) {
                    throw new BudgetExceeded(\sprintf('The script would make more than its %d bytes of values', $room));
                }
                $texts[$key] = self::texts($value, $keyed, $room, $made, $depth + 1);

                continue;
            }
            $text = \is_array($value) ? '' : Ops::text($value);
            if (($made += $keyed + 2 + self::encodedLength($text)) > $room) {
                throw new BudgetExceeded(\sprintf('The script would make more than its %d bytes of values', $room));
            }
            $texts[$key] = $text;
        }

        return $texts;
    }
}
