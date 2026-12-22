<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Packages\Application\Dto\ObjectQuery;
use OrillaCart\Packages\Application\Dto\PackageManifest;
use OrillaCart\Scripting\Application\Host\TimeFunctions;
use OrillaCart\Scripting\Domain\EmptyMap;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Shared\Domain\Money;

/**
 * What an extension declared about its objects and fields, read from its manifest: the fields of each object
 * kind with their kinds, which are indexed, and the fields it adds to the shop's records. Checks what a script
 * writes against them, and turns a script's query map into an ObjectQuery that only names indexed fields.
 */
final class ObjectDefinitions
{
    public const array OWNERS = ['product', 'order', 'customer'];
    /** The most a list or map field holds, as JSON. */
    public const int MOST_BYTES = 65536;
    /** The kinds of field that refer to a record: the shop's, or another of the extension's objects. */
    public const array REFERENCES = ['product', 'order', 'customer', 'object'];
    public const array FIELD_KINDS = ['text', 'number', 'money', 'boolean', 'date', 'datetime', 'choice', 'list', 'map', 'product', 'order', 'customer', 'object'];

    /** @var array<string, array<string, array<string, array{string, array<string, mixed>}>>> extension → type → field → [kind, options] */
    private array $objects = [];
    /** @var array<string, array<string, list<string>>> extension → type → indexed fields */
    private array $indexed = [];
    /** @var array<string, array<string, array<string, array{string, array<string, mixed>}>>> extension → owner → field → [kind, options] */
    private array $fields = [];
    /** @var array<string, true> */
    private array $read = [];

    public function __construct(private readonly PackageService $packages) {}

    /**
     * The declared fields of an object kind.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public function object(string $extension, string $type): array
    {
        $this->read($extension);

        return $this->objects[$extension][$type] ?? throw new ScriptError(\sprintf('The extension declares no object "%s".', $type));
    }

    /**
     * The fields to index: those the declaration indexes, and every reference, which queries, erasure and the
     * personal data export find records by.
     *
     * @return list<string>
     */
    public function indexed(string $extension, string $type): array
    {
        return self::indexing($this->object($extension, $type), $this->indexed[$extension][$type] ?? []);
    }

    /**
     * @param array<string, array{string, array<string, mixed>}> $declared
     * @param list<string>                                        $index
     *
     * @return list<string>
     */
    public static function indexing(array $declared, array $index): array
    {
        $fields = $index;
        foreach ($declared as $field => [$kind]) {
            if (\in_array($kind, self::REFERENCES, true) && !\in_array($field, $fields, true)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * What each object kind of a manifest indexes, for indexing the records again when an extension is enabled.
     *
     * @return array<string, list<string>> type → fields
     */
    public static function indexesOf(PackageManifest $manifest): array
    {
        $indexes = [];
        foreach ($manifest->ofKind('object') as $declaration) {
            $index = $declaration['props']['index'] ?? [];
            $listed = array_values(array_filter(array_map(self::word(...), \is_array($index) ? $index : []), static fn(string $f): bool => $f !== ''));
            $indexes[(string) $declaration['name']] = self::indexing(self::declaredFields($declaration['props']['fields'] ?? []), $listed);
        }

        return $indexes;
    }

    /**
     * The fields declared on one of the shop's kinds.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public function fields(string $extension, string $owner): array
    {
        if (!\in_array($owner, self::OWNERS, true)) {
            throw new ScriptError(\sprintf('Fields go on a product, an order or a customer, not "%s".', $owner));
        }
        $this->read($extension);

        return $this->fields[$extension][$owner] ?? [];
    }

    /**
     * The data a script gives, checked against the declaration: only declared fields, each of its kind.
     *
     * @param array<string, array{string, array<string, mixed>}> $declared
     * @param array<mixed>                                        $data
     * @param \DateTimeImmutable                                  $now      the shop's clock: a date or a moment
     *                                                                       written without a zone is read in its zone,
     *                                                                       and "tomorrow" from it
     *
     * @return array<string, mixed>
     */
    public static function check(array $declared, array $data, bool $whole, \DateTimeImmutable $now): array
    {
        $checked = [];
        foreach ($data as $field => $value) {
            $field = (string) $field;
            if (!isset($declared[$field])) {
                throw new ScriptError(\sprintf('No field "%s" is declared; the fields are %s.', $field, $declared === [] ? 'none' : implode(', ', array_keys($declared))));
            }
            $checked[$field] = self::value($field, $declared[$field][0], $declared[$field][1], $value, $now);
        }
        if ($whole) {
            foreach ($declared as $field => [$kind, $options]) {
                if (!\array_key_exists($field, $checked)) {
                    if (($options['required'] ?? false) === true) {
                        throw new ScriptError(\sprintf('The field "%s" is required.', $field));
                    }
                    $checked[$field] = $options['default'] ?? null;
                }
            }
        }

        return $checked;
    }

    /**
     * A script's query map as an ObjectQuery over indexed fields. Each filter carries the field's declared kind,
     * so that "2" in a text field is looked for as text and a text field named `order` is not taken for the
     * order reference.
     *
     * A date or a moment it compares with is read as a value of the field is (in the shop's zone when it names
     * none, "tomorrow" from the shop's clock) and given to the store as the store keeps them: a day as itself, a
     * moment in UTC.
     *
     * @param array<string, array{string, array<string, mixed>}> $declared the object's fields, as object() gives them
     * @param list<string>                                        $indexed
     */
    public static function query(mixed $map, array $declared, array $indexed, \DateTimeImmutable $now): ObjectQuery
    {
        if ($map !== null && !\is_array($map) && !$map instanceof EmptyMap) {
            throw new ScriptError(\sprintf('A query is a map, as { where: { state: "open" }, limit: 20 }, not %s.', Ops::kind($map)));
        }
        $map = \is_array($map) ? $map : [];
        if (isset($map['where']) && !\is_array($map['where']) && !$map['where'] instanceof EmptyMap) {
            throw new ScriptError(\sprintf('where is a map of fields and what they are, as { state: "open" }, not %s.', Ops::kind($map['where'])));
        }
        $unknown = array_diff(array_map(strval(...), array_keys($map)), ['where', 'order_by', 'limit', 'after']);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('A query takes where, order_by, limit and after, not "%s".', reset($unknown)));
        }
        $where = [];
        foreach (\is_array($map['where'] ?? null) ? $map['where'] : [] as $key => $value) {
            $parts = explode(' ', trim((string) $key), 2);
            $field = $parts[0];
            $operator = trim($parts[1] ?? '=');
            if (!\in_array($operator, ['=', '!=', '<', '<=', '>', '>=', 'in', 'not in'], true)) {
                throw new ScriptError(\sprintf('"%s" is not a comparison; use =, !=, <, <=, >, >=, in or not in.', $operator));
            }
            $kind = $declared[$field][0] ?? null;
            if ($field === 'id') {
                $kind = 'id';
            } elseif ($field === 'created_at' || $field === 'updated_at') {
                $kind = 'moment';
            } elseif ($kind === null || !\in_array($field, $indexed, true)) {
                throw new ScriptError(\sprintf('"%s" is not indexed: a query filters on the fields the declaration indexes (%s), the references, id, created_at or updated_at.', $field, $indexed === [] ? 'none' : implode(', ', $indexed)));
            }
            $value = Ops::plain($value);
            if ($operator === 'in' || $operator === 'not in') {
                if (!\is_array($value) || !array_is_list($value) || \count($value) > ObjectQuery::MOST_IN) {
                    throw new ScriptError(\sprintf('"%s %s" takes a list of at most %d values.', $field, $operator, ObjectQuery::MOST_IN));
                }
            } elseif ($value === null && $operator !== '=' && $operator !== '!=') {
                throw new ScriptError(\sprintf('"%s %s" cannot compare with null: = null and != null find what is empty and what is not.', $field, $operator));
            }
            if (\in_array($kind, ['date', 'datetime', 'moment'], true) && $value !== null) {
                $value = \is_array($value) ? array_map(static fn(mixed $one): ?string => $one === null ? null : self::compared($field, $kind, $one, $now), $value) : self::compared($field, $kind, $value, $now);
            }
            $where[] = [$field, $operator, $value, $kind];
        }
        $orderBy = Ops::text($map['order_by'] ?? 'id');
        $descending = str_starts_with($orderBy, '-');
        $orderBy = ltrim($orderBy, '-');
        if (!\in_array($orderBy, ['id', 'created_at', 'updated_at', ...$indexed], true)) {
            throw new ScriptError(\sprintf('"%s" is not indexed: a query orders by an indexed field, id, created_at or updated_at.', $orderBy));
        }
        $limit = Ops::integer($map['limit'] ?? 50);
        if ($limit < 1 || $limit > ObjectQuery::MOST) {
            throw new ScriptError(\sprintf('A query takes 1 to %d records.', ObjectQuery::MOST));
        }

        return new ObjectQuery($where, $orderBy, $descending, $limit, self::cursor($map['after'] ?? null, $orderBy));
    }

    /**
     * A date or a moment a query compares with, as the store keeps the field's values: a day (`date`) as the shop's
     * day it falls on, a moment (`datetime`, created_at, updated_at) in UTC. One the field could not hold is the
     * script's error, before any query is made.
     */
    private static function compared(string $field, string $kind, mixed $value, \DateTimeImmutable $now): string
    {
        try {
            $moment = TimeFunctions::momentIn(\is_string($value) ? $value : '', $now->getTimezone(), $now)->setTimezone($kind === 'date' ? $now->getTimezone() : new \DateTimeZone('UTC'));
        } catch (ScriptError) {
            throw new ScriptError(\sprintf('The field "%s" is compared with a date, not "%s".', $field, \is_scalar($value) ? mb_strimwidth((string) $value, 0, 40, '…') : Ops::kind($value)));
        }

        return $kind === 'date' ? $moment->format('Y-m-d') : $moment->format(\DATE_ATOM);
    }

    /**
     * Where a page starts: the `next` of the page before (what its last record was sorted by and its id), or, for
     * a query in the order of ids, the last id seen.
     *
     * @return list<mixed>|null
     */
    private static function cursor(mixed $after, string $orderBy): ?array
    {
        if ($after === null) {
            return null;
        }
        if (\is_int($after) || (\is_string($after) && ctype_digit($after))) {
            if ($orderBy !== 'id') {
                throw new ScriptError('A query in another order than by id starts its next page at the `next` page() gave, not at an id.');
            }

            return [(int) $after];
        }
        $decoded = \is_string($after) ? json_decode((string) base64_decode(strtr($after, '-_', '+/'), true), true) : null;
        if (!\is_array($decoded) || !array_is_list($decoded) || ($decoded[0] ?? null) !== $orderBy || !\is_int(end($decoded))) {
            throw new ScriptError('"after" is the `next` of a page of the same query, or an id.');
        }

        return \array_slice($decoded, 1);
    }

    /**
     * A cursor for the page after a record: what it is sorted by, then its id.
     *
     * @param list<mixed> $key
     */
    public static function nextCursor(string $orderBy, array $key): string
    {
        return rtrim(strtr(base64_encode((string) json_encode([$orderBy, ...$key])), '+/', '-_'), '=');
    }

    private function read(string $extension): void
    {
        if (isset($this->read[$extension])) {
            return;
        }
        $this->read[$extension] = true;
        foreach ($this->packages->loaded() as $loaded) {
            if ($loaded->slug === $extension) {
                $this->apply($extension, $loaded->manifest);
            }
        }
    }

    /**
     * Takes the declarations from this manifest for the extension, whatever is enabled: an extension's tests run
     * over the files as edited, draft or not. forget() afterwards reads the enabled declarations again.
     */
    public function use(string $extension, PackageManifest $manifest): void
    {
        $this->forget($extension);
        $this->read[$extension] = true;
        $this->apply($extension, $manifest);
    }

    public function forget(string $extension): void
    {
        unset($this->read[$extension], $this->objects[$extension], $this->indexed[$extension], $this->fields[$extension]);
    }

    private function apply(string $extension, PackageManifest $manifest): void
    {
        foreach ($manifest->ofKind('object') as $declaration) {
            $type = (string) $declaration['name'];
            $this->objects[$extension][$type] = self::declaredFields($declaration['props']['fields'] ?? []);
            $index = $declaration['props']['index'] ?? [];
            $this->indexed[$extension][$type] = array_values(array_filter(array_map(self::word(...), \is_array($index) ? $index : []), static fn(string $f): bool => $f !== ''));
        }
        foreach ($manifest->ofKind('fields') as $declaration) {
            $owner = $declaration['words'][1] ?? '';
            if (($declaration['words'][0] ?? '') === 'on' && \in_array($owner, self::OWNERS, true)) {
                $this->fields[$extension][$owner] = self::declaredFields($declaration['props']);
            }
        }
    }

    /** A declared word (`state`, `read`) or text as a string. */
    public static function word(mixed $value): string
    {
        if (\is_array($value)) {
            $spec = $value['$spec'] ?? '';

            return \is_string($spec) ? $spec : '';
        }

        return Ops::text($value);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function declaredFields(mixed $props): array
    {
        $fields = [];
        foreach (\is_array($props) ? $props : [] as $name => $spec) {
            $kind = \is_array($spec) ? ($spec['$spec'] ?? 'text') : 'text';
            if (!\is_string($kind) || !\in_array($kind, self::FIELD_KINDS, true)) {
                continue;
            }
            $options = [];
            foreach (\is_array($spec) ? $spec : [] as $option => $value) {
                if ($option !== '$spec') {
                    $options[(string) $option] = $value;
                }
            }
            $fields[(string) $name] = [$kind, $options];
        }

        return $fields;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function value(string $field, string $kind, array $options, mixed $value, \DateTimeImmutable $now): mixed
    {
        if ($value === null) {
            return null;
        }
        $wrong = static fn(string $what): ScriptError => new ScriptError(\sprintf('The field "%s" takes %s, not %s.', $field, $what, Ops::kind($value)));
        switch ($kind) {
            case 'text':
                $text = Ops::text($value);
                $longest = isset($options['longest']) ? Ops::integer($options['longest']) : 2000;

                return mb_strlen($text) > $longest ? throw new ScriptError(\sprintf('The field "%s" takes up to %d characters.', $field, $longest)) : $text;
            case 'number':
                if (\is_float($value) && !is_finite($value)) {
                    throw $wrong('a number');
                }
                if (\is_int($value) || \is_float($value)) {
                    return $value;
                }

                // A text of a number too large to be one is the script's error (Ops::numeric), not infinity kept.
                return \is_string($value) && is_numeric($value) ? Ops::numeric($value) : throw $wrong('a number');
            case 'money':
                // Kept with its currency, and given back as money in it.
                return Ops::pack($value instanceof Money ? $value : Money::of((string) Values::amount($value)));
            case 'boolean':
                // What a form sends is text: "0" and "false" are said, not true as a text with something in it is.
                if (\is_string($value)) {
                    return match (strtolower(trim($value))) {
                        '1', 'true', 'yes', 'on' => true,
                        '', '0', 'false', 'no', 'off' => false,
                        default => throw new ScriptError(\sprintf('The field "%s" takes true or false, not "%s".', $field, mb_strimwidth($value, 0, 40, '…'))),
                    };
                }

                return \is_bool($value) || \is_int($value) || \is_float($value) ? Ops::truthy($value) : throw $wrong('true or false');
            case 'date':
            case 'datetime':
                // As time.parse reads one: "" is no date, and 30 February is not 2 March. Without a zone of its own it
                // is the shop's (design 79); kept in the shop's zone, with its offset, as time.now() writes a moment.
                try {
                    $moment = TimeFunctions::momentIn(\is_string($value) ? $value : '', $now->getTimezone(), $now)->setTimezone($now->getTimezone());
                } catch (ScriptError) {
                    throw $wrong(\is_string($value) ? \sprintf('a date, which "%s" is not', mb_strimwidth($value, 0, 40, '…')) : 'a date');
                }

                return $kind === 'date' ? $moment->format('Y-m-d') : $moment->format(\DATE_ATOM);
            case 'choice':
                $text = Ops::text($value);
                $of = array_map(self::word(...), \is_array($options['of'] ?? null) ? $options['of'] : []);

                return \in_array($text, $of, true) ? $text : throw new ScriptError(\sprintf('The field "%s" takes one of %s.', $field, implode(', ', $of)));
            case 'list':
            case 'map':
                if ($kind === 'map' && $value instanceof EmptyMap) {
                    // `{}`: a map with nothing in it, kept as one.
                    return $value;
                }
                if ($kind === 'map' ? !Ops::isMap($value) && $value !== [] : !\is_array($value) || !array_is_list($value)) {
                    throw $wrong($kind === 'list' ? 'a list' : 'a map');
                }
                $packed = Ops::pack($value);
                // Walked before it is written: a value many times the cap is never written whole only to be refused.
                if (Ops::jsonOver($packed, self::MOST_BYTES)) {
                    throw new ScriptError(\sprintf('The field "%s" holds at most %d bytes as JSON, and this takes far more: keep long lists in records of their own.', $field, self::MOST_BYTES));
                }
                $json = json_encode($packed);
                if ($json === false) {
                    throw new ScriptError(\sprintf('The field "%s" cannot be kept: %s.', $field, json_last_error_msg()));
                }
                $bytes = \strlen($json);
                if ($bytes > self::MOST_BYTES) {
                    throw new ScriptError(\sprintf('The field "%s" holds at most %d bytes as JSON, not %d: keep long lists in records of their own.', $field, self::MOST_BYTES, $bytes));
                }

                return $packed;
            case 'product':
            case 'order':
            case 'customer':
            case 'object':
                $id = \is_array($value) ? ($value['id'] ?? ($value['number'] ?? null)) : $value;
                $id = Ops::integer($id);

                return $id > 0 ? ['$ref' => $kind, 'id' => $id] : throw $wrong('an id');
        }

        return $value;
    }
}
