<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * One situation an extension is tested and looked at in, as data: `examples/<name>.json` of its files (design 93). It holds
 * the answers of other services, each with the request it belongs to, the answers of the shop's reads, the settings, the
 * time and the views to draw. It has no conditions, and does not say what should come out: a test does.
 *
 * A field the format does not name is refused with its place in the file: a word written wrong would otherwise
 * be a situation nobody notices is missing.
 */
final readonly class Example
{
    public const string FOLDER = 'examples/';
    /** The most requests answered, and views drawn, in one situation. */
    private const int MOST_REQUESTS = 100;
    private const int MOST_VIEWS = 20;

    private const array FIELDS = ['title', 'now', 'settings', 'shop', 'http', 'shows'];
    private const array REQUEST = ['method', 'url', 'query', 'headers', 'json', 'form', 'body'];
    private const array RESPONSE = ['status', 'json', 'body', 'headers', 'truncated'];
    private const array METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];
    /** The kinds of view, each with what the shop hands it. */
    public const array VIEWS = [
        'site_block' => 'settings',
        'product_block' => 'settings',
        'page' => 'query',
        'admin_page' => 'query',
        'route' => 'query',
        'slot' => 'arguments',
        'email_part' => 'arguments',
    ];

    /**
     * @param array<string, string|bool|int|float>                                             $settings
     * @param array<string, mixed>                                                              $shop  by the keys a test's `shop` map takes
     * @param list<array{request: array<string, mixed>, response: array<string, mixed>}>       $http
     * @param list<array{kind: string, name: string, given: array<array-key, mixed>}>         $shows
     */
    private function __construct(
        public string $name,
        public string $title,
        public ?string $now,
        public array $settings,
        public array $shop,
        public array $http,
        public array $shows,
    ) {}

    /** The name of the example a file holds: "two-parcels" of examples/two-parcels.json; null for any other file. */
    public static function nameOf(string $path): ?string
    {
        return str_starts_with($path, self::FOLDER) && str_ends_with($path, '.json') ? substr($path, \strlen(self::FOLDER), -5) : null;
    }

    /**
     * The examples among an extension's files, by name.
     *
     * @param array<string, string> $files path → content
     *
     * @return array<string, self>
     *
     * @throws ScriptError for one that cannot be read, with its file
     */
    public static function among(array $files): array
    {
        $examples = [];
        foreach ($files as $path => $content) {
            $name = self::nameOf($path);
            if ($name !== null) {
                try {
                    $examples[$name] = self::read($name, $content);
                } catch (ScriptError $e) {
                    throw new ScriptError($path . ': ' . $e->getMessage(), 0, $e);
                }
            }
        }
        ksort($examples, \SORT_STRING);

        return $examples;
    }

    /** @throws ScriptError saying what is wrong and where */
    public static function read(string $name, string $json): self
    {
        // Read as a script reads JSON, so `{}` in an answer reaches it as `{}`.
        $data = self::map(Ops::fromJson($json), 'The file', self::FIELDS);
        $title = $data['title'] ?? null;
        if (!\is_string($title) || trim($title) === '') {
            throw new ScriptError('title is required: what the situation is, in a few words.');
        }
        $now = self::text($data, 'now', '');
        if ($now !== null) {
            try {
                TimeFunctions::momentIn($now, new \DateTimeZone('UTC'));
            } catch (ScriptError) {
                throw new ScriptError(\sprintf('now is a moment, as "2026-12-25 10:00", and not "%s".', mb_strimwidth($now, 0, 40, '…')));
            }
        }
        $settings = [];
        foreach (self::map($data['settings'] ?? [], 'settings') as $key => $value) {
            $settings[$key] = \is_scalar($value) ? $value : throw new ScriptError(\sprintf('settings.%s is a text, a number, true or false.', $key));
        }
        $http = [];
        foreach (self::items($data, 'http', self::MOST_REQUESTS) as $at => $entry) {
            $http[] = self::exchange($entry, "http[{$at}]");
        }
        $shows = [];
        foreach (self::items($data, 'shows', self::MOST_VIEWS) as $at => $entry) {
            $shows[] = self::view($entry, "shows[{$at}]");
        }

        return new self($name, trim($title), $now, $settings, self::map($data['shop'] ?? [], 'shop'), $http, $shows);
    }

    /** @return array{request: array<string, mixed>, response: array<string, mixed>} */
    private static function exchange(mixed $entry, string $where): array
    {
        $entry = self::map($entry, $where, ['request', 'response']);
        $request = self::map($entry['request'] ?? null, $where . '.request', self::REQUEST);
        if (!\in_array($request['method'] ?? null, self::METHODS, true)) {
            throw new ScriptError(\sprintf('%s.request.method is one of %s.', $where, implode(', ', self::METHODS)));
        }
        $url = $request['url'] ?? null;
        if (!\is_string($url) || !str_starts_with($url, 'https://')) {
            throw new ScriptError($where . '.request.url is an address that starts with https://; one that ends in * is any that starts so.');
        }
        foreach (['query', 'headers', 'form'] as $name) {
            if (isset($request[$name])) {
                $request[$name] = self::map($request[$name], "{$where}.request.{$name}");
            }
        }
        self::text($request, 'body', $where . '.request.');
        self::one($request, ['json', 'form', 'body'], $where . '.request');
        $response = self::map($entry['response'] ?? null, $where . '.response', self::RESPONSE);
        $status = $response['status'] ?? 200;
        if (!\is_int($status) || $status < 100 || $status > 599) {
            throw new ScriptError($where . '.response.status is a number from 100 to 599.');
        }
        $response['headers'] = self::map($response['headers'] ?? [], $where . '.response.headers');
        foreach ($response['headers'] as $name => $value) {
            \is_string($value) || throw new ScriptError(\sprintf('%s.response.headers.%s is a text.', $where, $name));
        }
        self::text($response, 'body', $where . '.response.');
        self::one($response, ['json', 'body'], $where . '.response');
        if (!\is_bool($response['truncated'] ?? false)) {
            throw new ScriptError($where . '.response.truncated is true or false.');
        }

        return ['request' => $request, 'response' => ['status' => $status] + $response];
    }

    /** @return array{kind: string, name: string, given: array<array-key, mixed>} */
    private static function view(mixed $entry, string $where): array
    {
        $entry = self::map($entry, $where, ['kind', 'name', 'settings', 'query', 'arguments']);
        $kind = $entry['kind'] ?? null;
        $takes = \is_string($kind) ? (self::VIEWS[$kind] ?? null) : null;
        if (!\is_string($kind) || $takes === null) {
            throw new ScriptError(\sprintf('%s.kind is one of %s.', $where, implode(', ', array_keys(self::VIEWS))));
        }
        $name = $entry['name'] ?? null;
        if (!\is_string($name) || $name === '') {
            throw new ScriptError($where . '.name is the view\'s name, as the script declares it.');
        }
        $other = array_diff(array_keys($entry), ['kind', 'name', $takes]);
        if ($other !== []) {
            throw new ScriptError(\sprintf('%s: a %s takes %s, not %s.', $where, $kind, $takes, reset($other)));
        }
        $given = $entry[$takes] ?? [];
        if ($takes === 'arguments' && (!\is_array($given) || !array_is_list($given))) {
            throw new ScriptError($where . '.arguments is a list: [ … ].');
        }

        return ['kind' => $kind, 'name' => $name, 'given' => $takes === 'arguments' && \is_array($given) ? $given : self::map($given, $where . '.' . $takes)];
    }

    /**
     * @param list<string>|null $fields those it may have, or null for any
     *
     * @return array<string, mixed>
     */
    private static function map(mixed $value, string $where, ?array $fields = null): array
    {
        if ($value !== [] && !Ops::isMap($value)) {
            throw new ScriptError(\sprintf('%s is a map: { … }.', $where));
        }
        $items = Ops::items($value);
        $map = [];
        foreach (\is_array($items) ? $items : [] as $key => $item) {
            if ($fields !== null && !\in_array($key, $fields, true)) {
                throw new ScriptError(\sprintf('%s has no field "%s": it takes %s.', $where, $key, implode(', ', $fields)));
            }
            $map[(string) $key] = $item;
        }

        return $map;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<mixed>
     */
    private static function items(array $data, string $name, int $most): array
    {
        $items = $data[$name] ?? [];
        if (!\is_array($items) || !array_is_list($items)) {
            throw new ScriptError(\sprintf('%s is a list: [ … ].', $name));
        }

        return \count($items) > $most ? throw new ScriptError(\sprintf('%s has at most %d entries.', $name, $most)) : $items;
    }

    /** @param array<string, mixed> $data */
    private static function text(array $data, string $name, string $where): ?string
    {
        $value = $data[$name] ?? null;

        return $value === null || \is_string($value) ? $value : throw new ScriptError(\sprintf('%s%s is a text.', $where, $name));
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $names of which it has one at most
     */
    private static function one(array $data, array $names, string $where): void
    {
        $has = array_values(array_intersect($names, array_keys($data)));
        if (\count($has) > 1) {
            throw new ScriptError(\sprintf('%s has one of %s, not %s.', $where, implode(', ', $names), implode(' and ', $has)));
        }
    }
}
