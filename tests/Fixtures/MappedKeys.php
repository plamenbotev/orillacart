<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;

/**
 * The unique keys of an entity, read from its Doctrine mapping, so an in-memory store refuses a second row with
 * one key as MySQL does (design 79, PLAN 1067). Before, the stores took it, and a test passed on code that fails
 * in a shop on every try (F8: two stock levels of one item in one stockroom).
 */
final class MappedKeys
{
    /** @var array<class-string, list<list<string>>> the properties of each unique key, by entity */
    private static array $keys = [];

    /**
     * Refuses $entity when another of $stored has the same values for one of its unique keys. A key with a null
     * part is not compared, as MySQL does not.
     *
     * @param iterable<object> $stored
     *
     * @throws UniqueConstraintViolationException
     */
    public static function refuseDuplicate(object $entity, iterable $stored): void
    {
        foreach (self::of($entity::class) as $key) {
            $values = self::values($entity, $key);
            if (\in_array(null, $values, true)) {
                continue;
            }
            foreach ($stored as $other) {
                if ($other !== $entity && $other::class === $entity::class && self::values($other, $key) === $values) {
                    throw new UniqueConstraintViolationException(new class (\sprintf('Duplicate entry for key (%s) of %s', implode(', ', $key), $entity::class)) extends AbstractException {}, null);
                }
            }
        }
    }

    /**
     * @param class-string $class
     *
     * @return list<list<string>>
     */
    public static function of(string $class): array
    {
        if (isset(self::$keys[$class])) {
            return self::$keys[$class];
        }
        $metadata = new ClassMetadata($class, new UnderscoreNamingStrategy(CASE_LOWER));
        $metadata->initializeReflection(new \Doctrine\Persistence\Mapping\RuntimeReflectionService());
        new AttributeDriver([])->loadMetadataForClass($class, $metadata);
        $keys = [];
        foreach ($metadata->table['uniqueConstraints'] ?? [] as $constraint) {
            $columns = \is_array($constraint) && \is_array($constraint['columns'] ?? null) ? $constraint['columns'] : [];
            $keys[] = array_values(array_map(static fn(mixed $column): string => self::property($metadata, \is_string($column) ? $column : ''), $columns));
        }
        foreach ($metadata->fieldMappings as $field => $mapping) {
            if ($mapping->unique === true) {
                $keys[] = [$field];
            }
        }

        return self::$keys[$class] = $keys;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function property(ClassMetadata $metadata, string $column): string
    {
        if (isset($metadata->fieldNames[$column])) {
            return $metadata->fieldNames[$column];
        }
        foreach ($metadata->associationMappings as $field => $association) {
            if ($association->isToOneOwningSide() && \in_array($column, array_map(static fn($join): string => $join->name, $association->joinColumns), true)) {
                return $field;
            }
        }

        throw new \LogicException(\sprintf('%s has no property for the key column %s.', $metadata->name, $column));
    }

    /**
     * @param list<string> $key
     *
     * @return list<mixed>
     */
    private static function values(object $entity, array $key): array
    {
        return array_map(static function (string $property) use ($entity): mixed {
            $value = new \ReflectionProperty($entity, $property)->getValue($entity);
            if (\is_object($value) && !$value instanceof \Stringable && !$value instanceof \BackedEnum && !$value instanceof \DateTimeInterface) {
                // A related entity: the same row is the same object in a store.
                return spl_object_id($value);
            }

            return $value instanceof \BackedEnum ? $value->value : $value;
        }, $key);
    }
}
