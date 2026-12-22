<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * What an add-on keeps in the shop's store (Registry::store()): fields of its own on the shop's records, and objects
 * of its own. Since version 42.
 */
final readonly class StoreDeclaration
{
    /**
     * @param string            $name    the add-on's, unique in the shop and never changed, as its data is found by it:
     *                                   lowercase letters and digits, from a letter, up to 40
     * @param string            $file    the plugin's main file, __FILE__ there: when that plugin is deleted, its data goes
     * @param string            $title   what people know the add-on by, translated: over its fields on the shop's
     *                                   screens, and over its data in a person's export
     * @param list<RecordField> $fields
     * @param list<ObjectType>  $objects
     */
    public function __construct(
        public string $name,
        public string $file,
        public string $title,
        public array $fields = [],
        public array $objects = [],
    ) {
        if (preg_match('/\A[a-z][a-z0-9]{0,39}\z/', $name) !== 1) {
            throw new \LogicException(\sprintf('The store\'s name "%s" is not made of lowercase letters and digits, from a letter, up to 40.', $name));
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
