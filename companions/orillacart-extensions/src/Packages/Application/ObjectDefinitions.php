<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StorePart;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * What an extension declared about its objects and fields, read from its manifest: the fields of each object
 * kind with their kinds, which are indexed, and the fields it adds to the shop's records. Checks what a script
 * writes against them, and turns a script's query map into the store's query.
 */
final class ObjectDefinitions
{
    public const array FIELD_KINDS = ['text', 'number', 'money', 'boolean', 'date', 'datetime', 'choice', 'list', 'map', 'product', 'order', 'customer', 'object'];
    /** The kinds that name a record of the shop's, or another of the extension's objects. */
    public const array REFERENCES = ['product', 'order', 'customer', 'object'];
    /** The most characters of a text, unless its declaration says fewer or more. */
    public const int LONGEST_TEXT = 2000;
    /** The most a list or a map holds, as JSON. */
    public const int MOST_BYTES = 65536;

    /** @var array<string, array<string, array<string, array{string, array<string, mixed>}>>> extension → type → field → [kind, options] */
    private array $objects = [];
    /** @var array<string, array<string, list<string>>> extension → type → indexed fields */
    private array $indexed = [];
    /** @var array<string, array<string, array<string, array{string, array<string, mixed>}>>> extension → owner → field → [kind, options] */
    private array $fields = [];
    /** @var array<string, StorePart> what each extension declares, as the store has it */
    private array $parts = [];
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

    /** What the store calls an object kind. */
    public function kept(string $extension, string $type): string
    {
        $this->object($extension, $type);

        return StoredValues::names(array_keys($this->objects[$extension]))[$type];
    }

    /** What the extension keeps, by what it declares now, for the shop's store. */
    public function part(string $extension): StorePart
    {
        $this->read($extension);

        return $this->parts[$extension] ??= self::partOf($extension, $this->objects[$extension] ?? [], $this->indexed[$extension] ?? [], $this->fields[$extension] ?? []);
    }

    /** The objects an extension of this manifest keeps, whatever runs now. */
    public static function declared(string $extension, PackageManifest $manifest): StorePart
    {
        $objects = [];
        $indexed = [];
        foreach ($manifest->ofKind('object') as $declaration) {
            [$objects[(string) $declaration['name']], $indexed[(string) $declaration['name']]] = self::objectOf($declaration['props']);
        }

        return self::partOf($extension, $objects, $indexed, []);
    }

    /**
     * @param array<string, array<string, array{string, array<string, mixed>}>> $objects by type
     * @param array<string, list<string>>                                        $indexed by type
     * @param array<string, array<string, array{string, array<string, mixed>}>> $fields  by the shop's kind
     */
    private static function partOf(string $extension, array $objects, array $indexed, array $fields): StorePart
    {
        $onRecords = [];
        foreach ($fields as $kind => $declared) {
            foreach (DeclaredField::all($declared) as $field) {
                $onRecords[] = $field->on(ShopRecord::from($kind));
            }
        }
        $types = [];
        foreach (StoredValues::names(array_keys($objects)) as $type => $kept) {
            $types[] = StoredValues::object($kept, $objects[$type], self::indexing($objects[$type], $indexed[$type] ?? []));
        }

        return new StorePart($extension, $extension, $onRecords, $types);
    }

    /**
     * An object's fields, and those its declaration indexes.
     *
     * @param array<string, mixed> $props
     *
     * @return array{array<string, array{string, array<string, mixed>}>, list<string>}
     */
    private static function objectOf(array $props): array
    {
        $index = $props['index'] ?? [];

        return [self::declaredFields($props['fields'] ?? []), array_values(array_filter(array_map(self::word(...), \is_array($index) ? $index : []), static fn(string $f): bool => $f !== ''))];
    }

    /** @param array<string, mixed> $options */
    public static function default(array $options): mixed
    {
        $default = $options['default'] ?? null;

        return \is_array($default) && isset($default['$spec']) ? self::word($default) : $default;
    }

    /**
     * The fields declared on one of the shop's kinds.
     *
     * @return array<string, array{string, array<string, mixed>}>
     */
    public function fields(string $extension, string $owner): array
    {
        if (!\in_array($owner, ExtensionDeclarations::OWNERS, true)) {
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
                    $checked[$field] = self::value($field, $kind, $options, self::default($options), $now);
                }
            }
        }

        return $checked;
    }

    /**
     * A script's query map as the store's query, which refuses a field that is not indexed. Each value is compared as
     * the field's declared kind, so that "2" in a text field is looked for as text and a text field named `order` is
     * not taken for the order reference.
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
        // A field of a name the store has for itself is not one a query goes by.
        $names = array_diff_key(StoredValues::names(array_keys($declared)), array_flip(['id', 'created_at', 'updated_at']));
        $where = [];
        foreach (\is_array($map['where'] ?? null) ? $map['where'] : [] as $key => $value) {
            [$field, $compares] = explode(' ', trim((string) $key), 2) + [1 => ''];
            // What the store does not go by is left as it is, for the store to refuse.
            $kind = match ($field) {
                'id' => 'id',
                'created_at', 'updated_at' => 'moment',
                default => \in_array($field, $indexed, true) && StoredValues::compares($declared[$field][0] ?? 'list') ? $declared[$field][0] : null,
            };
            $value = Ops::plain($value);
            if ($kind !== null) {
                $one = static fn(mixed $one): mixed => $one === null ? null : StoredValues::compared($kind, \in_array($kind, ['date', 'datetime', 'moment'], true) ? self::compared($field, $kind, $one, $now) : $one);
                $isList = str_ends_with(trim($compares), 'in');
                $value = $isList && \is_array($value) && array_is_list($value) ? array_map($one, $value) : ($isList ? $value : $one($value));
            }
            $where[trim(($names[$field] ?? $field) . ' ' . trim($compares))] = $value;
        }
        $orderBy = Ops::text($map['order_by'] ?? 'id');
        $by = ltrim($orderBy, '-');
        $after = $map['after'] ?? null;
        if (\is_int($after) || (\is_string($after) && ctype_digit($after))) {
            if ($by !== 'id') {
                throw new ScriptError('A query in another order than by id starts its next page at the `next` page() gave, not at an id.');
            }
            // The last id seen. Two spaces, which the store reads as one: a script may compare ids beside it.
            $where[$orderBy === 'id' ? 'id  >' : 'id  <'] = (int) $after;
            $after = null;
        } elseif ($after !== null && !\is_string($after)) {
            $after = '';
        }

        return new ObjectQuery($where, (str_starts_with($orderBy, '-') ? '-' : '') . ($names[$by] ?? $by), Ops::integer($map['limit'] ?? 50), $after);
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
        unset($this->read[$extension], $this->parts[$extension], $this->objects[$extension], $this->indexed[$extension], $this->fields[$extension]);
    }

    private function apply(string $extension, PackageManifest $manifest): void
    {
        foreach ($manifest->ofKind('object') as $declaration) {
            $type = (string) $declaration['name'];
            [$this->objects[$extension][$type], $this->indexed[$extension][$type]] = self::objectOf($declaration['props']);
        }
        foreach ($manifest->ofKind('fields') as $declaration) {
            $owner = $declaration['words'][1] ?? '';
            if (($declaration['words'][0] ?? '') === 'on' && \in_array($owner, ExtensionDeclarations::OWNERS, true)) {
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
                $longest = isset($options['longest']) ? Ops::integer($options['longest']) : self::LONGEST_TEXT;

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
