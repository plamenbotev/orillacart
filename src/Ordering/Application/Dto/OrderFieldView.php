<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application\Dto;

use OrillaCart\Ordering\Domain\FieldAnswer;
use OrillaCart\Shared\Security\Shows;

/**
 * An answer to an add-on's checkout field, with the field's label as it was asked.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class OrderFieldView
{
    public function __construct(
        public string $id,
        public string $label,
        public string $answer,
        /** What the form sent, as the add-ons' order adjusters read it; null: the answer. */
        public ?string $value = null,
    ) {}

    public static function fromAnswer(FieldAnswer $field): self
    {
        return new self($field->id, $field->label, $field->answer, $field->value);
    }

    public function toAnswer(): FieldAnswer
    {
        return new FieldAnswer($this->id, $this->label, $this->answer, $this->value);
    }
}
