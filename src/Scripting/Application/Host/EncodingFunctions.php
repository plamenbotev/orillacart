<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Host;

use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Domain\EmptyMap;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;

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
            new HostFunction('url.encode', static fn(Context $c, mixed $text): string => $c->text(rawurlencode(Ops::text($text))), 1, 1, 'url.encode(text): the text safe in a part of an address: a space as %20, & and + escaped'),
            new HostFunction('url.decode', static fn(Context $c, mixed $text): string => $c->text(rawurldecode(Ops::text($text))), 1, 1, 'url.decode(text): the text an address part holds, its %xx decoded'),
            new HostFunction('url.query', static fn(Context $c, mixed $values): string => $c->text(self::query($values)), 1, 1, 'url.query({ key: value, … }): the map as an address\'s query, without the "?": email=a%2Bb%40example.com&page=2; a list or map inside as key[]=… or key[name]=…'),
            new HostFunction('base64.encode', static function (Context $c, mixed $text, mixed $forUrls = false): string {
                $encoded = base64_encode(Ops::text($text));

                return $c->text(Ops::flag($forUrls ?? false, 'for_urls') ? rtrim(strtr($encoded, '+/', '-_'), '=') : $encoded);
            }, 1, 2, 'base64.encode(text, for_urls?): the text in base64, as HTTP Basic sign-in and many providers take it; for_urls true writes the URL-safe kind (- and _, no =)'),
            new HostFunction('base64.decode', static function (Context $c, mixed $text): string {
                $text = strtr(Ops::text($text), '-_', '+/');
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
    public static function withQuery(string $url, mixed $query): string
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

        return $url . (str_contains($url, '?') ? '&' : '?') . self::query($query) . $fragment;
    }

    /**
     * A map as a query or a form body: values as text (true as "true"), null left out, lists and maps inside as
     * key[]=… and key[name]=…, as PHP and most providers read them.
     */
    public static function query(mixed $values): string
    {
        if ($values instanceof EmptyMap) {
            return '';
        }
        if (!\is_array($values)) {
            throw new ScriptError('A query is a map of values: { page: 2 }');
        }

        return http_build_query(self::texts($values), '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    private static function texts(array $values): array
    {
        Ops::walked(\count($values));
        $texts = [];
        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }
            $value = Ops::items($value);
            $texts[$key] = \is_array($value) ? ($value === [] ? '' : self::texts($value)) : Ops::text($value);
        }

        return $texts;
    }
}
