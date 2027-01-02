<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCart\Extension\Web\SentHeader;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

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
    /** The most keys one extension keeps at a time, and the most bytes under all of them. */
    public const int CACHE_KEYS = 1000;
    public const int CACHE_TOTAL_BYTES = 8388608;
    public const int JOB_PAYLOAD_BYTES = 65536;
    public const int JOB_DAYS_AHEAD = 90;
    /** How many of what a search found its pages reach: past them every page reads all before it. */
    public const int SEARCH_REACH = 10000;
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
        // Walked before it is written: a value many times the cap is never written whole only to be refused.
        if (Ops::jsonOver($packed, self::CACHE_BYTES)) {
            throw new ScriptError(\sprintf('A kept value is at most %d bytes as JSON, and this one takes far more', self::CACHE_BYTES));
        }
        $json = json_encode($packed);
        if ($json === false) {
            throw new ScriptError('The value cannot be kept: ' . json_last_error_msg());
        }
        $bytes = \strlen($json);
        if ($bytes > self::CACHE_BYTES) {
            throw new ScriptError(\sprintf('A kept value is at most %d bytes as JSON, not %d', self::CACHE_BYTES, $bytes));
        }

        return $packed;
    }

    public static function cacheSeconds(mixed $seconds): int
    {
        $number = Ops::integer($seconds);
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
        if ($at !== null && $at > $now->modify('+' . self::JOB_DAYS_AHEAD . ' days')) {
            // What waits holds what it was given, a person's data too: it does not wait for years.
            throw new ScriptError(\sprintf('A job is due within %d days: for later, a job that pushes the next', self::JOB_DAYS_AHEAD));
        }
        $key = ($options['key'] ?? null) === null ? null : Ops::text($options['key']);
        if ($key !== null && ($key === '' || mb_strlen($key) > 100)) {
            throw new ScriptError('A job\'s key is 1 to 100 characters');
        }

        return [$at, $key];
    }

    /** The payload as the queue keeps it: money with its currency. */
    public static function jobPayload(mixed $payload): mixed
    {
        $bytes = Ops::jsonOver($payload, self::JOB_PAYLOAD_BYTES) ? null : \strlen(Ops::json($payload));
        if ($bytes === null || $bytes > self::JOB_PAYLOAD_BYTES) {
            throw new ScriptError(\sprintf('A job\'s payload is at most %d bytes as JSON, not %s: keep ids in it and look the rest up in the job', self::JOB_PAYLOAD_BYTES, $bytes ?? 'far more'));
        }

        return Ops::pack($payload);
    }

    /**
     * What jobs.forget is given to choose the jobs by, as the queue compares it with a payload: a map that names
     * something, never all of them.
     *
     * @return array<array-key, mixed>
     */
    public static function jobsHaving(mixed $having): array
    {
        $packed = \is_array($having) && $having !== [] && !array_is_list($having) ? self::jobPayload($having) : null;
        if (!\is_array($packed)) {
            throw new ScriptError('jobs.forget takes a map of what the jobs were given: jobs.forget("remind", { email: event.person })');
        }

        return $packed;
    }

    /**
     * Whether a job's payload has these values: each one named is there and the same, at any depth. The queue's own
     * rule (DbalJobQueue::forgetWith), for the list a test keeps.
     *
     * @param mixed $having what jobsHaving() made of the values, as the payload is written
     */
    public static function jobHas(mixed $payload, mixed $having): bool
    {
        return \is_array($payload) && \is_array($having) && array_replace_recursive($payload, $having) === $payload;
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
        if ($options instanceof EmptyMap) {
            return [];
        }
        if (!\is_array($options)) {
            throw new ScriptError(\sprintf('%s takes its options as a map: { %s }', $function, implode(', ', self::HTTP_OPTIONS)));
        }
        $unknown = array_diff(array_map(strval(...), array_keys($options)), self::HTTP_OPTIONS);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('%s takes no option "%s": it takes %s', $function, reset($unknown), implode(', ', self::HTTP_OPTIONS)));
        }
        // A map where a map is meant, a text where a text is: headers given as a text were sent as none.
        foreach (['headers', 'form'] as $name) {
            $given = $options[$name] ?? null;
            if ($given instanceof EmptyMap) {
                $options[$name] = [];
            } elseif ($given !== null && (!\is_array($given) || ($given !== [] && array_is_list($given)))) {
                throw new ScriptError(\sprintf('%s takes %s as a map: { name: value }', $function, $name));
            }
        }
        if (isset($options['body']) && !\is_string($options['body'])) {
            throw new ScriptError(\sprintf('%s takes body as a text: json sends a value as JSON, form a map as a form', $function));
        }
        $bodies = array_keys(array_filter(['json' => \array_key_exists('json', $options), 'form' => isset($options['form']), 'body' => isset($options['body'])]));
        if (\count($bodies) > 1) {
            throw new ScriptError(\sprintf('%s sends one body: %s were given', $function, implode(' and ', $bodies)));
        }

        return $options;
    }

    /**
     * What an http call sends: its headers and its body, checked as the shop checks them, so a test refuses the
     * header and the body the shop would refuse. The body is made no larger than the room the run has left.
     *
     * @param array<mixed> $options as httpOptions() gave them
     * @param int          $room    the bytes the run may still make (Context::room())
     *
     * @return array{array<string, string>, string|null} the headers and the body
     */
    public static function httpSent(array $options, int $room = Ops::ROOM): array
    {
        $headers = [];
        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $name => $value) {
            $name = (string) $name;
            $value = Ops::text($value);
            $refusal = SentHeader::refusal($name, $value);
            if ($refusal !== null) {
                throw new ScriptError($refusal);
            }
            $headers[$name] = $value;
        }
        // A content type the script gave, in any case, is the one sent.
        $typed = \in_array('content-type', array_map(strtolower(...), array_keys($headers)), true);
        $body = null;
        if (\array_key_exists('json', $options)) {
            $body = Ops::json($options['json'], $room);
            if (!$typed) {
                $headers['Content-Type'] = 'application/json';
            }
        } elseif (\is_array($options['form'] ?? null)) {
            $body = EncodingFunctions::query($options['form'], $room);
            if (!$typed) {
                $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            }
        } elseif (isset($options['body'])) {
            $body = Ops::text($options['body']);
        }

        return [$headers, $body];
    }
}
