<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What other services answer in a test or a preview: the entries of its example and those of the `http` map a test writes itself, which go first (design 93). A request
 * is compared with what an entry says of it, and no more. Entries of the same request answer in their order, and
 * the last one repeats: "pending", then "delivered".
 */
final class HttpAnswers
{
    /** @var list<array{request: array<string, mixed>, answers: list<mixed>, asked: int}> */
    private array $entries = [];

    /**
     * @param array<array-key, mixed> $map     a test's own: "METHOD url", "url" for any method, or either ending in `*`
     * @param Example|null            $example whose entries answer what the map does not
     */
    public function __construct(array $map, ?Example $example = null)
    {
        // The most exact key answers: an address with its method, then the address, then the start of one.
        $keys = array_map(strval(...), array_keys($map));
        $rank = static fn(string $key): int => str_ends_with($key, '*') ? 2 : (str_contains($key, ' ') ? 0 : 1);
        usort($keys, static fn(string $a, string $b): int => $rank($a) <=> $rank($b));
        foreach ($keys as $key) {
            [$method, $url] = str_contains($key, ' ') ? explode(' ', $key, 2) : [null, $key];
            $this->add(['method' => $method, 'url' => $url, 'whole' => true], $map[$key]);
        }
        foreach ($example->http ?? [] as $entry) {
            $this->add($entry['request'], $entry['response']);
        }
    }

    /**
     * @param array<string, string> $headers as they are sent
     *
     * @return array{status: int, headers: array<string, string>, body: string, json: mixed, truncated: bool}
     *
     * @throws ScriptError for a request no entry is of, with the nearest one and what differs
     */
    public function answer(string $method, string $url, array $headers, ?string $body): array
    {
        $nearest = null;
        foreach ($this->entries as $at => $entry) {
            $differs = self::differences($entry['request'], $method, $url, $headers, $body);
            if ($differs === []) {
                $answer = $entry['answers'][min($entry['asked'], \count($entry['answers']) - 1)];
                ++$this->entries[$at]['asked'];

                return self::shaped($answer);
            }
            // One of another address altogether is no help.
            if (!isset($differs['url']) && ($nearest === null || \count($differs) < \count($nearest[1]))) {
                $nearest = [self::written($entry['request']), $differs];
            }
        }

        throw new ScriptError(\sprintf('The test has no answer for %s %s: add "%s %s": { status: 200, json: { … } } to its http map, or the request to its example%s', $method, $url, $method, $url, $nearest === null ? '' : \sprintf('. The nearest is %s, but %s', $nearest[0], implode(' and ', $nearest[1]))));
    }

    /** @return list<string> the requests with an answer nobody asked for */
    public function unused(): array
    {
        $unused = [];
        foreach ($this->entries as $entry) {
            $answers = \count($entry['answers']);
            if ($entry['asked'] < $answers) {
                $unused[] = self::written($entry['request']) . ($answers === 1 ? '' : \sprintf(' (%d of its %d answers)', $answers - $entry['asked'], $answers));
            }
        }

        return $unused;
    }

    /** @param array<string, mixed> $request */
    private function add(array $request, mixed $answer): void
    {
        foreach ($this->entries as $at => $entry) {
            if (self::same($entry['request'], $request)) {
                $this->entries[$at]['answers'][] = $answer;

                return;
            }
        }
        $this->entries[] = ['request' => $request, 'answers' => [$answer], 'asked' => 0];
    }

    /** @param array<string, mixed> $request */
    private static function written(array $request): string
    {
        return trim(Ops::text($request['method'] ?? '') . ' ' . Ops::text($request['url'] ?? ''));
    }

    /**
     * What of the request is not as the entry says, by its part; none when the entry is of it.
     *
     * @param array<string, mixed>  $entry
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private static function differences(array $entry, string $method, string $url, array $headers, ?string $body): array
    {
        $differs = [];
        if (isset($entry['method']) && $entry['method'] !== $method) {
            $differs['method'] = \sprintf('it is of %s', Ops::text($entry['method']));
        }
        // An entry that writes a query of its own, or is a test's key, is of the whole address; another of what stands before the "?".
        $pattern = Ops::text($entry['url'] ?? '');
        $address = ($entry['whole'] ?? false) === true || str_contains($pattern, '?') ? $url : strtok($url, '?#');
        if (str_ends_with($pattern, '*') ? !str_starts_with($url, substr($pattern, 0, -1)) : $address !== $pattern) {
            $differs['url'] = 'it is of another address';
        }
        if (isset($entry['query'])) {
            $differs += self::named('the query', self::pairs(EncodingFunctions::query($entry['query'])), self::pairs((string) parse_url($url, \PHP_URL_QUERY)));
        }
        if (\is_array($entry['headers'] ?? null)) {
            $differs += self::named('the header', array_change_key_case(array_map(Ops::text(...), $entry['headers'])), array_change_key_case($headers));
        }
        if (isset($entry['form'])) {
            $differs += self::named('the form', self::pairs(EncodingFunctions::query($entry['form'])), self::pairs($body ?? ''));
        }
        if (isset($entry['body']) && $entry['body'] !== $body) {
            $differs['body'] = 'the body is another';
        }
        if (\array_key_exists('json', $entry)) {
            try {
                $sent = Ops::fromJson($body ?? '');
            } catch (ScriptError) {
                $differs['json'] = 'the body could not be read as JSON';

                return $differs;
            }
            $why = self::differs($entry['json'], $sent, 'json');
            if ($why !== null) {
                $differs['json'] = $why;
            }
        }

        return $differs;
    }

    /**
     * @param array<array-key, string> $expected
     * @param array<array-key, string> $sent
     *
     * @return array<string, string>
     */
    private static function named(string $what, array $expected, array $sent): array
    {
        $differs = [];
        foreach ($expected as $name => $value) {
            if (!isset($sent[$name])) {
                $differs["{$what} {$name}"] = \sprintf('%s "%s" is missing', $what, $name);
            } elseif ($sent[$name] !== $value) {
                $differs["{$what} {$name}"] = \sprintf('%s "%s" is "%s" and not "%s"', $what, $name, self::short($sent[$name]), self::short($value));
            }
        }

        return $differs;
    }

    /**
     * What of a value is not as written: in a map the fields written, with others beside them; a list whole. Null when
     * nothing is.
     */
    private static function differs(mixed $written, mixed $sent, string $where): ?string
    {
        if (Ops::isMap($written)) {
            if (!Ops::isMap($sent)) {
                return $where . ' is not a map';
            }
            [$written, $sent] = [(array) Ops::items($written), (array) Ops::items($sent)];
            foreach ($written as $key => $value) {
                if (!\array_key_exists($key, $sent)) {
                    return \sprintf('%s.%s is missing', $where, $key);
                }
                $why = self::differs($value, $sent[$key], $where . '.' . $key);
                if ($why !== null) {
                    return $why;
                }
            }

            return null;
        }

        return self::same($written, $sent) ? null : \sprintf('%s is %s and not %s', $where, self::short(Ops::json($sent)), self::short(Ops::json($written)));
    }

    /** Whether two values are the same: 5 and 5.0 are, "5" and 5 are not; a map's fields in any order. */
    private static function same(mixed $a, mixed $b): bool
    {
        if (Ops::isMap($a) !== Ops::isMap($b)) {
            return false;
        }
        [$a, $b] = [Ops::items($a), Ops::items($b)];
        if (\is_array($a) && \is_array($b)) {
            return \count($a) === \count($b) && array_all($a, static fn(mixed $value, int|string $key): bool => \array_key_exists($key, $b) && self::same($value, $b[$key]));
        }

        return $a === $b || ((\is_int($a) || \is_float($a)) && (\is_int($b) || \is_float($b)) && (float) $a === (float) $b);
    }

    /** @return array<string, string> a query's or a form's values, by name as it is written there */
    private static function pairs(string $query): array
    {
        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair !== '') {
                [$name, $value] = [...explode('=', $pair, 2), ''];
                $pairs[urldecode($name)] = urldecode($value);
            }
        }

        return $pairs;
    }

    private static function short(string $text): string
    {
        return mb_strimwidth($text, 0, 80, '…');
    }

    /**
     * An answer as `http.*` gives it.
     *
     * @return array{status: int, headers: array<string, string>, body: string, json: mixed, truncated: bool}
     */
    private static function shaped(mixed $given): array
    {
        $answer = \is_array($given) ? $given : ['body' => $given];
        $json = $answer['json'] ?? null;
        $body = isset($answer['body']) ? Ops::text($answer['body']) : ($json === null ? '' : Ops::json($json));
        if ($json === null && $body !== '') {
            try {
                $json = Ops::fromJson($body);
            } catch (ScriptError) {
                $json = null;
            }
        }
        $headers = [];
        foreach (\is_array($answer['headers'] ?? null) ? $answer['headers'] : [] as $header => $value) {
            $headers[strtolower((string) $header)] = Ops::text($value);
        }
        $truncated = Ops::truthy($answer['truncated'] ?? false);

        // A body cut short is no JSON, as with the shop.
        return ['status' => isset($answer['status']) ? Ops::integer($answer['status']) : 200, 'headers' => $headers, 'body' => $body, 'json' => $truncated ? null : $json, 'truncated' => $truncated];
    }
}
