<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * What one part of an add-on keeps, apart from what its other parts and the add-on itself keep: such as one form of a
 * plugin for forms, or one of the scripts a plugin runs. Since version 42.
 */
final readonly class StorePart
{
    /**
     * @param string            $name    the part's, unique among the add-on's and never changed, as its data is found by it:
     *                                   lowercase letters, digits and underscores, from a letter, up to 40. Its fields
     *                                   are shown under it: extensions.<name>, {{ ext.<name>.product.<field> }}
     * @param string            $title   what people know the part by, translated
     * @param list<RecordField> $fields
     * @param list<ObjectType>  $objects
     */
    public function __construct(
        public string $name,
        public string $title,
        public array $fields = [],
        public array $objects = [],
    ) {
        if (preg_match('/\A[a-z][a-z0-9_]{0,39}\z/', $name) !== 1) {
            throw new \LogicException(\sprintf('The store\'s name "%s" is not made of lowercase letters, digits and underscores, from a letter, up to 40.', $name));
        }
        if (trim($title) === '') {
            throw new \LogicException(\sprintf('The store "%s" has no title.', $name));
        }
        $names = [
            ...array_map(static fn(RecordField $field): string => $field->on->value . ' ' . strtolower($field->name), $fields),
            ...array_map(static fn(ObjectType $type): string => strtolower($type->name), $objects),
        ];
        if (\count(array_unique($names)) !== \count($names)) {
            throw new \LogicException(\sprintf('Two fields on one record, or two objects, of the store "%s" have one name.', $name));
        }
    }
}
