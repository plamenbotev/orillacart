<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Host;

use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;

/**
 * What the host asks of a script's arguments where a test stands in for the host: the cache's keys, values and
 * seconds, a job's options and payload, the hosts an extension may call. The shop's functions and a test's
 * doubles (ScriptTests) both ask here, so a test refuses what the shop would.
 */
final class HostRules
{
    /** The longest a value is kept: 30 days. */
    public const int CACHE_SECONDS = 2592000;
    public const int CACHE_BYTES = 65536;
    public const int JOB_PAYLOAD_BYTES = 65536;
    public const array HTTP_OPTIONS = ['query', 'json', 'body', 'form', 'headers', 'timeout'];

    public static function cacheKey(mixed $key): string
    {
        $text = Ops::text($key);
        if ($text === '' || mb_strlen($text) > 200) {
            throw new ScriptError('A key is 1 to 200 characters');
        }

        return $text;
    }

    /** The value as the cache keeps it: money with its currency. */
    public static function cacheValue(mixed $value): mixed
    {
        if ($value === null) {
            throw new ScriptError('null is not kept: cache.forget(key) drops a value');
        }
        $packed = Ops::pack($value);
        $bytes = \strlen((string) json_encode($packed));
        if ($bytes > self::CACHE_BYTES) {
            throw new ScriptError(\sprintf('A kept value is at most %d bytes as JSON, not %d', self::CACHE_BYTES, $bytes));
        }

        return $packed;
    }

    public static function cacheSeconds(mixed $seconds): int
    {
        $number = (int) Ops::text($seconds);
        if ($number < 1 || $number > self::CACHE_SECONDS) {
            throw new ScriptError(\sprintf('A value is kept for 1 to %d seconds (30 days)', self::CACHE_SECONDS));
        }

        return $number;
    }

    /**
     * The options of jobs.push: when the job is due, counted from now in now's timezone, and its key.
     *
     * @return array{?\DateTimeImmutable, ?string}
     */
    public static function jobOptions(mixed $options, \DateTimeImmutable $now): array
    {
        if ($options === null) {
            return [null, null];
        }
        if (\is_string($options)) {
            $options = ['at' => $options];
        }
        if (!\is_array($options)) {
            throw new ScriptError('jobs.push takes its options as { at: moment, key: text }');
        }
        $unknown = array_diff(array_map(strval(...), array_keys($options)), ['at', 'key']);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('jobs.push takes no option "%s": only at and key', reset($unknown)));
        }
        $at = ($options['at'] ?? null) === null ? null : TimeFunctions::momentIn(Ops::text($options['at']), $now->getTimezone(), $now);
        $key = ($options['key'] ?? null) === null ? null : Ops::text($options['key']);
        if ($key !== null && ($key === '' || mb_strlen($key) > 100)) {
            throw new ScriptError('A job\'s key is 1 to 100 characters');
        }

        return [$at, $key];
    }

    /** The payload as the queue keeps it: money with its currency. */
    public static function jobPayload(mixed $payload): mixed
    {
        $bytes = \strlen(Ops::json($payload));
        if ($bytes > self::JOB_PAYLOAD_BYTES) {
            throw new ScriptError(\sprintf('A job\'s payload is at most %d bytes as JSON, not %d: keep ids in it and look the rest up in the job', self::JOB_PAYLOAD_BYTES, $bytes));
        }

        return Ops::pack($payload);
    }

    /** @param list<string> $declared the jobs the extension declares */
    public static function jobName(mixed $name, array $declared): string
    {
        $name = Ops::text($name);
        if (!\in_array($name, $declared, true)) {
            throw new ScriptError(\sprintf('The extension declares no job "%s": add `job "%s" fn(payload) { … }`.', $name, $name));
        }

        return $name;
    }

    /**
     * The host of an address the extension may call: one it declared, any case.
     *
     * @param list<string> $hosts the hosts the extension declared and a manager granted
     */
    public static function calledHost(string $url, array $hosts): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!\is_string($host) || $host === '') {
            // Not the address itself: a key in its query would reach the run log.
            throw new ScriptError('That is not an address with a host: write https://host/path.');
        }
        // Hosts are case-insensitive: API.Example.com is the api.example.com the extension declared.
        $host = strtolower($host);
        if (!\in_array($host, array_map(strtolower(...), $hosts), true)) {
            throw new ScriptError(\sprintf('The extension may not call %s: declare the host in needs.http and enable it again.', $host));
        }

        return $host;
    }

    /**
     * The options of an http call: a map of the ones it knows.
     *
     * @return array<mixed>
     */
    public static function httpOptions(string $function, mixed $options): array
    {
        if ($options === null) {
            return [];
        }
        if (!\is_array($options)) {
            throw new ScriptError(\sprintf('%s takes its options as a map: { %s }', $function, implode(', ', self::HTTP_OPTIONS)));
        }
        $unknown = array_diff(array_map(strval(...), array_keys($options)), self::HTTP_OPTIONS);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('%s takes no option "%s": it takes %s', $function, reset($unknown), implode(', ', self::HTTP_OPTIONS)));
        }

        return $options;
    }
}
