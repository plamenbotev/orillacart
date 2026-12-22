<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Plugin;

use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Records\Domain\RecordRefused;

/**
 * The class a plugin's objects of one kind are of, checked when the plugin registers: a mismatch shows at once, not on
 * the first object a customer makes.
 *
 * @template T of object
 *
 * @implements ObjectShape<T>
 */
final readonly class PluginObjectClass implements ObjectShape
{
    /** @var array<string, \ReflectionProperty> by field */
    private array $properties;
    /** @var array<string, true> the fields the constructor takes */
    private array $constructed;

    /**
     * @param \ReflectionClass<T> $class
     *
     * @throws \LogicException for a class that does not fit the fields
     */
    private function __construct(private ObjectType $type, private \ReflectionClass $class)
    {
        if (!$class->isInstantiable()) {
            throw $this->mistake('cannot be made');
        }
        $properties = [];
        foreach ($class->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic() && !$property->isVirtual()) {
                $properties[$property->getName()] = $property;
            }
        }
        $constructed = [];
        foreach ($class->getConstructor()?->getParameters() ?? [] as $parameter) {
            if (array_any($type->fields, static fn(Field $field): bool => $field->name === $parameter->getName())) {
                $constructed[$parameter->getName()] = true;
            } elseif (!$parameter->isOptional()) {
                throw $this->mistake(\sprintf('needs a "%s" to be made, which is not a field', $parameter->getName()));
            }
        }
        foreach ($type->fields as $field) {
            $property = $properties[$field->name] ?? throw $this->mistake(\sprintf('has no public property "%s"', $field->name));
            if (!self::fits($field->kind, $property->getType())) {
                throw $this->mistake(\sprintf('has a property "%s" of another type than the field\'s', $field->name));
            }
            if (!isset($constructed[$field->name]) && ($property->isReadOnly() || $property->isPrivateSet() || $property->isProtectedSet())) {
                throw $this->mistake(\sprintf('has a property "%s" that only its constructor could set, and does not take', $field->name));
            }
        }
        $extra = array_diff(array_keys($properties), array_column($type->fields, 'name'));
        if ($extra !== []) {
            throw $this->mistake(\sprintf('has a public property "%s", which is no field, so it would be lost', reset($extra)));
        }
        $this->properties = $properties;
        $this->constructed = $constructed;
    }

    /**
     * @template C of object
     *
     * @param class-string<C> $class
     *
     * @return self<C>
     *
     * @throws \LogicException for a class that does not fit the fields
     */
    public static function of(ObjectType $type, string $class): self
    {
        if (!class_exists($class)) {
            throw new \LogicException(\sprintf('The object "%s" names the class %s, which there is not.', $type->name, $class));
        }

        return new self($type, new \ReflectionClass($class));
    }

    /** A field nothing was kept for (one added later) has its property's or parameter's default. */
    public function make(array $values): object
    {
        $values = array_filter($values, fn(mixed $value, string $field): bool => $value !== null || $this->takesNull($field), \ARRAY_FILTER_USE_BOTH);
        try {
            $object = $this->class->newInstance(...array_intersect_key($values, $this->constructed));
            foreach (array_diff_key($values, $this->constructed) as $field => $value) {
                $this->properties[$field]->setValue($object, $value);
            }
        } catch (\ArgumentCountError $e) {
            throw new \LogicException(\sprintf('An object "%s" is kept without a value that %s needs: a field added later takes null or has a default.', $this->type->name, $this->class->getName()), 0, $e);
        }

        return $object;
    }

    public function values(mixed $data): array
    {
        if (!\is_object($data) || !$this->class->isInstance($data)) {
            throw new RecordRefused('The store takes a "%s" as %s, not %s.', values: [$this->type->name, $this->class->getName(), get_debug_type($data)]);
        }
        $values = [];
        foreach ($this->type->fields as $field) {
            $property = $this->properties[$field->name];
            $values[$field->name] = $property->isInitialized($data) ? $property->getValue($data) : throw new RecordRefused('The field "%s" is not set.', values: [$field->name]);
        }

        return $values;
    }

    public function check(string $field, mixed $value): void
    {
        if ($value === null && !$this->takesNull($field)) {
            throw new RecordRefused('The field "%s" is never empty.', values: [$field]);
        }
        if (\is_float($value) && ltrim((string) $this->properties[$field]->getType(), '?') === 'int') {
            throw new RecordRefused('The field "%s" takes a whole number.', values: [$field]);
        }
    }

    private function takesNull(string $field): bool
    {
        return $this->properties[$field]->getType()?->allowsNull() === true;
    }

    private static function fits(Kind $kind, ?\ReflectionType $type): bool
    {
        $names = array_values(array_diff(match (true) {
            $type instanceof \ReflectionNamedType => [$type->getName()],
            $type instanceof \ReflectionUnionType => array_map(strval(...), $type->getTypes()),
            default => [''],
        }, ['null']));
        sort($names);

        return \in_array($names, match ($kind) {
            Kind::Text, Kind::Choice, Kind::Day => [['string']],
            Kind::Number => [['int'], ['float'], ['float', 'int']],
            Kind::Bool => [['bool']],
            Kind::Date => [[\DateTimeImmutable::class]],
            Kind::List, Kind::Map, Kind::Money => [['array']],
            Kind::Order, Kind::Product, Kind::Customer => [['int']],
        }, true);
    }

    private function mistake(string $what): \LogicException
    {
        return new \LogicException(\sprintf('The class %s of the object "%s" %s.', $this->class->getName(), $this->type->name, $what));
    }
}
