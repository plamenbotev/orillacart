<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Search\Application\Dto\DocumentOption;
use OrillaCart\Search\Application\FacetSource;

/**
 * The add-ons' product fields that say they filter, as facets of the search index. In a script: `fields on product {
 * material: choice { of: ["wool", "cotton"], label: "Material", filter: true } }` puts each product's material
 * into its search document as an option of the attribute "Material", so a search filter on "Material" works
 * as one on a real attribute does. A list field gives one option per item; a boolean, yes or no.
 */
final readonly class RecordFieldFacets implements FacetSource
{
    public function __construct(private RecordFields $fields) {}

    public function options(array $productIds): array
    {
        $filtered = $this->filtered();
        if ($filtered === [] || $productIds === []) {
            return [];
        }
        $options = [];
        foreach ($this->fields->values('product', $productIds, $filtered) as $productId => $byExtension) {
            foreach ($filtered as $section) {
                foreach ($section->fields as $field) {
                    foreach (self::names($field, $byExtension[$section->extension][$field->name] ?? null) as $name) {
                        $options[$productId][] = new DocumentOption($field->declaredLabel(), $name);
                    }
                }
            }
        }

        return $options;
    }

    public function attributeNames(): array
    {
        $names = [];
        foreach ($this->filtered() as $section) {
            foreach ($section->fields as $field) {
                $names[] = $field->declaredLabel();
            }
        }

        return array_values(array_unique($names));
    }

    /** @return list<FieldSection> the sections with the fields of theirs that filter */
    private function filtered(): array
    {
        return array_values(array_filter(array_map(static fn(FieldSection $section): ?FieldSection => $section->only(static fn(FieldSpec $field): bool => $field->filter), $this->fields->declared('product'))));
    }

    /** @return list<string> */
    private static function names(FieldSpec $field, mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        if ($field->kind === 'list' && \is_array($value)) {
            $names = [];
            foreach ($value as $item) {
                if (\is_scalar($item) && (string) $item !== '') {
                    $names[] = (string) $item;
                }
            }

            return $names;
        }

        return [$field->text($value)];
    }
}
