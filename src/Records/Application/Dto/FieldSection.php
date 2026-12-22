<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Dto;

use OrillaCart\Records\Domain\RecordOwner;

/**
 * The fields one add-on declared on one of the shop's kinds: a block of the "Extensions" section of the product, order
 * or customer screen, built from the declaration.
 */
final readonly class FieldSection
{
    /** The add-on's id. */
    public string $extension;

    /**
     * @param RecordOwner     $owner  whose they are; not told outside, where the add-on's id is enough
     * @param string          $name   the add-on's name, the block's title
     * @param list<FieldSpec> $fields
     */
    public function __construct(
        private RecordOwner $owner,
        public string $name,
        public array $fields,
    ) {
        $this->extension = $owner->name;
    }

    public function owner(): RecordOwner
    {
        return $this->owner;
    }

    /** @param \Closure(FieldSpec): bool $which */
    public function only(\Closure $which): ?self
    {
        $fields = array_values(array_filter($this->fields, $which));

        return $fields === [] ? null : new self($this->owner, $this->name, $fields);
    }

    /** @return array<string, array{string, array<string, mixed>}> each field's kind and what it may hold */
    public function declared(): array
    {
        $declared = [];
        foreach ($this->fields as $field) {
            $declared[$field->name] = [$field->kind, ['required' => $field->required, 'default' => $field->default, 'of' => $field->of]];
        }

        return $declared;
    }

    public function field(string $name): ?FieldSpec
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }
}
