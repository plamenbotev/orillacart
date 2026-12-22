<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * A kind of object the add-on keeps, such as an appointment. Since version 42.
 *
 *     new ObjectType('appointment', [
 *         new Field('order', Kind::Order),
 *         new Field('startsAt', Kind::Date, indexed: true),
 *         new Field('note', Kind::Text),
 *     ], Appointment::class)
 *
 * With a class, the store takes and gives objects of that class, and array values by field otherwise. The class has a
 * public property for each field, of its name, and no other; what its constructor takes are fields too, or optional.
 * The types are string (Text, Choice, Day), int, float or int|float (Number), bool, DateTimeImmutable (Date), array (List,
 * Map, Money) and int (Order, Product, Customer): with "?" where the field may be empty. A field added later is empty in the
 * objects kept before, so its property takes null or has a default.
 */
final readonly class ObjectType
{
    /**
     * @param string            $name   lowercase first letter, then letters, digits and underscores, up to 40; for good
     * @param list<Field>       $fields
     * @param class-string|null $class
     */
    public function __construct(
        public string $name,
        public array $fields,
        public ?string $class = null,
    ) {
        if (preg_match(Field::NAME, $name) !== 1) {
            throw new \LogicException(\sprintf('A kind of object cannot be called "%s": it takes a lowercase letter, then letters, digits and underscores, up to 40.', $name));
        }
        if ($fields === []) {
            throw new \LogicException(\sprintf('The object "%s" has no fields.', $name));
        }
        // The database reads "startsAt" and "startsat" as one name.
        if (\count(array_unique(array_map(static fn(Field $field): string => strtolower($field->name), $fields))) !== \count($fields)) {
            throw new \LogicException(\sprintf('Two fields of the object "%s" have one name.', $name));
        }
    }
}
