<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * An extension's objects and fields as the shop's store has them. The store knows no reference to another of the
 * extension's objects (its number is kept), takes names from a lowercase letter only, and none in a map that begins
 * with a $, which is how a script's money inside one is marked: this turns each into what the store takes, and back.
 */
final class StoredValues
{
    /** Names the store has for itself (Field). */
    private const array TAKEN = ['id', 'type', 'created_at', 'updated_at'];

    /**
     * What the store calls each name a script declares: the same, but for one it does not take.
     *
     * @param list<string> $declared
     *
     * @return array<string, string>
     */
    public static function names(array $declared): array
    {
        $names = [];
        $seen = self::TAKEN;
        foreach ($declared as $name) {
            // The store reads "startsAt" and "startsat" as one name.
            $names[$name] = preg_match(Field::NAME, $name) === 1 && !\in_array(strtolower($name), $seen, true) ? $name : 'x_' . md5($name);
            $seen[] = strtolower($name);
        }

        return $names;
    }

    /**
     * @param array<string, array{string, array<string, mixed>}> $declared the fields, as ObjectDefinitions reads them
     * @param list<string>                                        $indexed
     */
    public static function object(string $name, array $declared, array $indexed): ObjectType
    {
        $fields = [];
        foreach (self::names(array_keys($declared)) as $field => $kept) {
            [$kind, $options] = $declared[$field];
            $fields[] = new Field($kept, self::kind($kind), \in_array($field, $indexed, true) && self::compares($kind), longest: self::longest($options));
        }

        // An object of no fields is still one to count.
        return new ObjectType($name, $fields === [] ? [new Field('x_none', Kind::Text)] : $fields);
    }

    /** Whether queries may go by a field of the kind. */
    public static function compares(string $kind): bool
    {
        return $kind !== 'list' && $kind !== 'map';
    }

    /** @param array<string, mixed> $options */
    public static function longest(array $options): int
    {
        return max(1, isset($options['longest']) ? Ops::integer($options['longest']) : ObjectDefinitions::LONGEST_TEXT);
    }

    /** The store's kind of a script's; a choice is a text, checked here, so what was chosen stays when the choices change. */
    public static function kind(string $kind): Kind
    {
        return match ($kind) {
            'number', 'object' => Kind::Number,
            'money' => Kind::Money,
            'boolean' => Kind::Bool,
            'date' => Kind::Day,
            'datetime' => Kind::Date,
            'list' => Kind::List,
            'map' => Kind::Map,
            'product' => Kind::Product,
            'order' => Kind::Order,
            'customer' => Kind::Customer,
            default => Kind::Text,
        };
    }

    /** A value as ObjectDefinitions::check() answers it, as the store takes it. */
    public static function kept(string $kind, mixed $checked): mixed
    {
        return match (true) {
            $checked === null => null,
            $kind === 'money' && \is_array($checked) => ['amount' => $checked['$money'] ?? null, 'currency' => $checked['currency'] ?? null],
            $kind === 'datetime' && \is_string($checked) => new \DateTimeImmutable($checked, new \DateTimeZone('UTC')),
            \in_array($kind, ObjectDefinitions::REFERENCES, true) && \is_array($checked) => $checked['id'] ?? null,
            // `{}` is a map with nothing in it.
            $kind === 'list', $kind === 'map' => \is_array($checked) ? self::marked($checked) : [],
            default => $checked,
        };
    }

    /**
     * A value of the store's as a script reads it: money as money, a moment in the shop's zone.
     *
     * @param \DateTimeZone $zone the shop's
     */
    public static function given(string $kind, mixed $kept, \DateTimeZone $zone): mixed
    {
        return match (true) {
            $kept === null => null,
            $kind === 'money' && \is_array($kept) => Ops::unpack(['$money' => $kept['amount'] ?? null, 'currency' => $kept['currency'] ?? null]),
            $kept instanceof \DateTimeImmutable => $kept->setTimezone($zone)->format(\DATE_ATOM),
            \in_array($kind, ObjectDefinitions::REFERENCES, true) => ['$ref' => $kind, 'id' => $kept],
            \is_array($kept) => Ops::unpack(self::unmarked($kept)),
            default => $kept,
        };
    }

    /**
     * A value a script's query compares a field with, as the store takes it: as loosely as a script compares.
     *
     * @param string $kind a field's, or "id" or "moment"
     */
    public static function compared(string $kind, mixed $value): mixed
    {
        return match ($kind) {
            'id', 'product', 'order', 'customer' => self::id($value),
            'object' => self::id($value),
            'number' => self::number($value),
            'money' => number_format(self::number($value), 4, '.', ''),
            'boolean' => (float) self::number($value) !== 0.0,
            'moment', 'datetime' => \is_string($value) ? new \DateTimeImmutable($value, new \DateTimeZone('UTC')) : $value,
            'date' => $value,
            default => \is_string($value) ? $value : (string) json_encode($value),
        };
    }

    private static function id(mixed $value): int
    {
        $id = \is_array($value) ? ($value['id'] ?? ($value['number'] ?? 0)) : $value;

        return is_numeric($id) ? (int) $id : 0;
    }

    private static function number(mixed $value): int|float
    {
        $number = \is_array($value) ? ($value['id'] ?? 0) : $value;

        return match (true) {
            \is_int($number), \is_float($number) => $number,
            \is_bool($number) => (int) $number,
            is_numeric($number) => (float) $number,
            default => $number === '' || $number === [] ? 0 : 1,
        };
    }

    /**
     * Each name in a list or a map that begins with a $, or with what marks one here, with a ~ before it.
     *
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private static function marked(array $value): array
    {
        $marked = [];
        foreach ($value as $name => $one) {
            $marked[\is_string($name) && preg_match('/\A[$~]/', $name) === 1 ? '~' . $name : $name] = \is_array($one) ? self::marked($one) : $one;
        }

        return $marked;
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<mixed>
     */
    private static function unmarked(array $value): array
    {
        $unmarked = [];
        foreach ($value as $name => $one) {
            $unmarked[\is_string($name) && str_starts_with($name, '~') ? substr($name, 1) : $name] = \is_array($one) ? self::unmarked($one) : $one;
        }

        return $unmarked;
    }
}
