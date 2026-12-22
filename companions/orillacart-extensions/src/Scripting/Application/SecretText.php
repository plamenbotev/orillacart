<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/**
 * Finds an extension's secrets in text, for every place that shows what a run did: the debugger's recordings, the
 * run's log lines and errors, the shop's log (PLAN 1006, 1012). One check, so all of them hide the same.
 */
final class SecretText
{
    public const string DOTS = '•••';

    /** Runs of base64 or hex letters long enough to hold a secret, read back to see whether they do. */
    private const string ENCODED = '~[A-Za-z0-9+/_-]{12,}={0,2}~';

    /**
     * The text with each secret in it as dots: written out, as in an address or in JSON, or inside a run of base64
     * or hex letters that reads back to one (an `Authorization: Basic …` header), then the whole run.
     *
     * @param list<string> $secrets
     */
    public static function hidden(string $text, array $secrets): string
    {
        $secrets = array_values(array_filter($secrets, static fn(string $secret): bool => $secret !== ''));
        if ($secrets === []) {
            return $text;
        }
        foreach ($secrets as $secret) {
            $text = str_replace(array_values(array_unique([
                $secret,
                rawurlencode($secret),
                substr((string) json_encode($secret, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1),
                substr((string) json_encode($secret), 1, -1),
            ])), self::DOTS, $text);
        }

        return (string) preg_replace_callback(self::ENCODED, static fn(array $run): string => self::readsAs($run[0], $secrets) ? self::DOTS : $run[0], $text);
    }

    /**
     * Whether the text holds a secret as hidden() finds one, or is a piece of one.
     *
     * @param list<string> $secrets
     */
    public static function holds(string $text, array $secrets): bool
    {
        foreach ($secrets as $secret) {
            if ($secret !== '' && \strlen($text) >= 6 && str_contains($secret, $text)) {
                return true;
            }
        }

        return self::hidden($text, $secrets) !== $text;
    }

    /** @param non-empty-list<string> $secrets */
    private static function readsAs(string $run, array $secrets): bool
    {
        $hex = ctype_xdigit($run) && \strlen($run) % 2 === 0 ? hex2bin($run) : false;
        foreach ([base64_decode(strtr($run, '-_', '+/'), true), $hex] as $read) {
            if (!\is_string($read)) {
                continue;
            }
            foreach ($secrets as $secret) {
                if (str_contains($read, $secret)) {
                    return true;
                }
            }
        }

        return false;
    }
}
