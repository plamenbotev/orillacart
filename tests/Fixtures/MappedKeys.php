<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;

/**
 * What the database refuses of a row, read from the entity's Doctrine mapping, so an in-memory store refuses it as
 * MySQL does (design 79, PLAN 1067, 1145, 1147). Before, the stores took it, and a test passed on code that fails
 * in a shop on every try (F8: two stock levels of one item in one stockroom).
 *
 * - A second row with one unique key, compared as MySQL's _ci collations compare text: whatever the letter case,
 *   the accents and the spaces at the end.
 * - Text longer than its column: WordPress turns MySQL's strict mode off, so the database cuts it without a word.
 * - Both for the rows saved with the entity (its cascaded children: a product's variations, an order's grants), as
 *   the database checks them on the same save.
 */
final class MappedKeys
{
    /** @var array<class-string, ClassMetadata<object>> */
    private static array $metadata = [];
    /** @var array<class-string, list<list<string>>> the properties of each unique key, by entity */
    private static array $keys = [];

    /**
     * Refuses $entity, or a row saved with it, when another of $stored (or of theirs) has the same values for one of
     * its unique keys, or when one keeps text longer than its column. A key with a null part is not compared, as
     * MySQL does not.
     *
     * @param iterable<object> $stored
     *
     * @throws UniqueConstraintViolationException
     * @throws \LengthException for text the database would cut
     */
    public static function refuseDuplicate(object $entity, iterable $stored): void
    {
        self::check($entity, \is_array($stored) ? array_values($stored) : iterator_to_array($stored, false));
    }

    /**
     * Refuses text longer than its column, in $entity and the rows saved with it.
     *
     * @throws \LengthException
     */
    public static function refuseTooLong(object $entity): void
    {
        self::check($entity, []);
    }

    /** Whether MySQL's _ci collations hold two texts the same: letter case, accents and trailing spaces aside. */
    public static function same(string $one, string $other): bool
    {
        return self::collated($one) === self::collated($other);
    }

    /**
     * Whether `LIKE '%part%'` finds the part in the text under a _ci collation: letter case and accents aside. LIKE
     * compares letter by letter, so a letter that "=" reads as two ("ß" as "ss", "Æ" as "ae") is only itself there.
     */
    public static function contains(string $text, string $part): bool
    {
        // The part's own trailing spaces are searched for: LIKE does not pad.
        return str_contains(self::collated($text . '.', true), substr(self::collated($part . '.', true), 0, -1));
    }

    /** Which of two texts MySQL's _ci collations sort first, as `ORDER BY` does: "apple", "bulky", "Fragile". */
    public static function order(string $one, string $other): int
    {
        return self::collated($one) <=> self::collated($other);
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
        $metadata = self::metadata($class);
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
        // An id the code gives (a SKU's, a provider's event's), not the database: a second row with it is refused.
        if ($metadata->generatorType === ClassMetadata::GENERATOR_TYPE_NONE && $metadata->identifier !== []) {
            $keys[] = array_values($metadata->identifier);
        }

        return self::$keys[$class] = $keys;
    }

    /**
     * Whether an entity of $class keeps text in a column of limited length, or saves rows with it that do.
     *
     * @param class-string $class
     */
    public static function hasBoundedText(string $class): bool
    {
        $metadata = self::metadata($class);
        foreach ($metadata->fieldMappings as $mapping) {
            if (\in_array($mapping->type, ['string', 'ascii_string'], true)) {
                return true;
            }
        }

        return $metadata->embeddedClasses !== [];
    }

    /**
     * The entities saved with one of $class, as its mapping cascades a save to them.
     *
     * @param class-string $class
     *
     * @return list<class-string>
     */
    public static function cascaded(string $class): array
    {
        $children = [];
        foreach (self::metadata($class)->associationMappings as $association) {
            if (\in_array('persist', $association->cascade, true)) {
                $children[] = $association->targetEntity;
            }
        }

        return $children;
    }

    /**
     * @param list<object> $others
     */
    private static function check(object $entity, array $others): void
    {
        self::refuseLonger($entity, self::metadata($entity::class));
        foreach (self::of($entity::class) as $key) {
            $values = self::values($entity, $key);
            if (\in_array(null, $values, true)) {
                continue;
            }
            foreach ($others as $other) {
                if ($other !== $entity && $other::class === $entity::class && self::sameValues(self::values($other, $key), $values)) {
                    throw new UniqueConstraintViolationException(new class (\sprintf('Duplicate entry for key (%s) of %s', implode(', ', $key), $entity::class)) extends AbstractException {}, null);
                }
            }
        }
        foreach (self::metadata($entity::class)->associationMappings as $field => $association) {
            if (!\in_array('persist', $association->cascade, true)) {
                continue;
            }
            $children = self::related($entity, $field);
            $theirs = array_merge(...array_map(static fn(object $other): array => $other::class === $entity::class && $other !== $entity ? self::related($other, $field) : [], $others));
            foreach ($children as $child) {
                self::check($child, [...$theirs, ...$children]);
            }
        }
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function refuseLonger(object $entity, ClassMetadata $metadata): void
    {
        foreach ($metadata->fieldMappings as $field => $mapping) {
            if (!\in_array($mapping->type, ['string', 'ascii_string'], true) || str_contains($field, '.')) {
                continue;
            }
            $value = self::read($entity, $field);
            $text = $value instanceof \BackedEnum ? $value->value : $value;
            $length = $mapping->length ?? 255;
            if (\is_string($text) && mb_strlen($text) > $length) {
                throw new \LengthException(\sprintf('%s::$%s is %d characters, longer than its column (%d): the database would cut it without a word.', $entity::class, $field, mb_strlen($text), $length));
            }
        }
        foreach ($metadata->embeddedClasses as $field => $embedded) {
            $value = self::read($entity, $field);
            if (\is_object($value)) {
                self::refuseLonger($value, self::metadata($value::class));
            }
        }
    }

    /**
     * @return list<object>
     */
    private static function related(object $entity, string $field): array
    {
        $value = self::read($entity, $field);

        $related = [];
        foreach ($value instanceof Collection ? $value->toArray() : (\is_array($value) ? $value : [$value]) as $one) {
            if (\is_object($one)) {
                $related[] = $one;
            }
        }

        return $related;
    }

    private static function read(object $entity, string $property): mixed
    {
        if (str_contains($property, '.')) {
            [$outer, $inner] = explode('.', $property, 2);
            $value = self::read($entity, $outer);

            return \is_object($value) ? self::read($value, $inner) : null;
        }
        for ($class = new \ReflectionClass($entity); $class !== false; $class = $class->getParentClass()) {
            if ($class->hasProperty($property)) {
                $reflection = $class->getProperty($property);

                return $reflection->isInitialized($entity) ? $reflection->getValue($entity) : null;
            }
        }

        return null;
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private static function metadata(string $class): ClassMetadata
    {
        if (isset(self::$metadata[$class])) {
            return self::$metadata[$class];
        }
        $metadata = new ClassMetadata($class, new UnderscoreNamingStrategy(CASE_LOWER));
        $metadata->initializeReflection(new \Doctrine\Persistence\Mapping\RuntimeReflectionService());
        new AttributeDriver([])->loadMetadataForClass($class, $metadata);

        return self::$metadata[$class] = $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function property(ClassMetadata $metadata, string $column): string
    {
        if (isset($metadata->fieldNames[$column])) {
            return $metadata->fieldNames[$column];
        }
        // A column of an embedded value (HeldTokens in a token): its property, as Doctrine names it, "tokens.accessHash".
        foreach ($metadata->embeddedClasses as $field => $embedded) {
            $prefix = $embedded->columnPrefix === false ? '' : ($embedded->columnPrefix ?? $field . '_');
            if ($prefix !== '' && !str_starts_with($column, $prefix)) {
                continue;
            }
            $inner = self::metadata($embedded->class);
            $rest = substr($column, \strlen($prefix));
            if (isset($inner->fieldNames[$rest])) {
                return $field . '.' . $inner->fieldNames[$rest];
            }
        }
        foreach ($metadata->associationMappings as $field => $association) {
            if ($association->isToOneOwningSide() && \in_array($column, array_map(static fn($join): string => $join->name, $association->joinColumns), true)) {
                return $field;
            }
        }

        throw new \LogicException(\sprintf('%s has no property for the key column %s.', $metadata->name, $column));
    }

    /**
     * @param list<mixed> $one
     * @param list<mixed> $other
     */
    private static function sameValues(array $one, array $other): bool
    {
        foreach ($one as $index => $value) {
            $theirs = $other[$index] ?? null;
            if (\is_string($value) && \is_string($theirs) ? !self::same($value, $theirs) : $value !== $theirs) {
                return false;
            }
        }

        return true;
    }

    /** Letters no decomposition takes apart, as the collation reads them (iconv's transliteration gave these). */
    private const array LETTERS = ['æ' => 'ae', 'œ' => 'oe', 'ß' => 'ss', 'ø' => 'o', 'đ' => 'd', 'ł' => 'l'];

    /**
     * Text as a _ci collation compares it: trailing spaces off (PAD SPACE), each letter in lower case and without
     * its accent where it has a Latin base ("É" is "e", "ß" is "ss"). Other scripts keep their letters, in lower case.
     * Letter by letter, as LIKE compares, a letter whose base is two letters stays one, in lower case ("ẞ" is "ß").
     */
    private static function collated(string $text, bool $letterByLetter = false): string
    {
        $folded = '';
        foreach (mb_str_split(rtrim($text, ' ')) as $character) {
            $lower = mb_strtolower($character);
            if (\strlen($lower) === 1) {
                $folded .= $lower;
                continue;
            }
            // The letter without its accents, the same on every platform (PLAN 1198): iconv's transliteration
            // gave "o" on one machine and "^o" on another.
            $decomposed = \Normalizer::normalize($lower, \Normalizer::FORM_D);
            $plain = preg_replace('/\p{Mn}+/u', '', \is_string($decomposed) ? $decomposed : $lower) ?? $lower;
            $plain = self::LETTERS[$plain] ?? $plain;
            $whole = preg_match('/^[a-z]+$/', $plain) === 1 && (!$letterByLetter || \strlen($plain) === 1);
            $folded .= $whole ? $plain : $lower;
        }

        return $folded;
    }

    /**
     * @param list<string> $key
     *
     * @return list<mixed>
     */
    private static function values(object $entity, array $key): array
    {
        return array_map(static function (string $property) use ($entity): mixed {
            $value = self::read($entity, $property);
            if ($value instanceof \Stringable) {
                return (string) $value;
            }
            if ($value instanceof \DateTimeInterface) {
                // One moment, whatever zone it is written in.
                return $value->format('U.u');
            }
            if ($value instanceof \BackedEnum) {
                return $value->value;
            }

            // A related entity: the same row is the same object in a store.
            return \is_object($value) ? spl_object_id($value) : $value;
        }, $key);
    }
}
