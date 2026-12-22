<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Plugin;

use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Records\Domain\RecordRefused;

/**
 * Objects without a class: every declared field with its value, null where none was kept.
 *
 * @implements ObjectShape<array<string, mixed>>
 */
final readonly class PlainObjects implements ObjectShape
{
    public function __construct(private ObjectType $type) {}

    public function make(array $values): array
    {
        return $values + $this->empty();
    }

    public function values(mixed $data): array
    {
        return \is_array($data) ? $data + $this->empty() : throw new RecordRefused('The store takes a "%s" as values by field: it was declared without a class.', values: [$this->type->name]);
    }

    public function check(string $field, mixed $value): void
    {
        // An array holds whatever the field takes.
    }

    /** @return array<string, null> */
    private function empty(): array
    {
        return array_fill_keys(array_column($this->type->fields, 'name'), null);
    }
}
