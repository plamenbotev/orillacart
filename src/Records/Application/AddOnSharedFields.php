<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Extension\Data\SharedField;
use OrillaCart\Extension\Data\SharedFields;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Application\Plugin\PluginValues;

/** The fields add-ons share, for the others to read. */
final readonly class AddOnSharedFields implements SharedFields
{
    private const int MOST = 500;

    public function __construct(private RecordFields $fields, private ObjectStore $store) {}

    public function on(ShopRecord $record): array
    {
        $shared = [];
        foreach ($this->sections($record) as $section) {
            foreach ($section->fields as $field) {
                $shared[] = new SharedField(self::key($section, $field), $section->extension, $section->name, $field->label, $field->declared()->kind, $field->of, PluginValues::given($field->declared()->kind, $field->default));
            }
        }

        return $shared;
    }

    public function of(ShopRecord $record, int $id): array
    {
        $values = [];
        foreach ($this->sections($record) as $section) {
            $kept = $this->store->fieldsOf($section->owner(), $record->value, $id);
            foreach ($section->fields as $field) {
                $values[self::key($section, $field)] = PluginValues::given($field->declared()->kind, $kept[$field->name] ?? $field->default);
            }
        }

        return $values;
    }

    public function values(ShopRecord $record, string $key, int $after = 0, int $limit = self::MOST): array
    {
        if ($limit < 1 || $limit > self::MOST) {
            throw new \InvalidArgumentException(\sprintf('A page holds 1 to %d records, not %d.', self::MOST, $limit));
        }
        foreach ($this->sections($record) as $section) {
            foreach ($section->fields as $field) {
                if (self::key($section, $field) === $key) {
                    return array_map(static fn(mixed $kept): mixed => PluginValues::given($field->declared()->kind, $kept), $this->store->fieldAfter($section->owner(), $record->value, $field->name, $after, $limit));
                }
            }
        }

        throw new \InvalidArgumentException(\sprintf('No add-on that is on shares a field "%s" of this kind of record.', $key));
    }

    /** @return list<FieldSection> */
    private function sections(ShopRecord $record): array
    {
        return array_values(array_filter(array_map(static fn(FieldSection $section): ?FieldSection => $section->only(static fn(FieldSpec $field): bool => $field->shared), $this->fields->declared($record->value))));
    }

    private static function key(FieldSection $section, FieldSpec $field): string
    {
        return $section->extension . '.' . $field->name;
    }
}
