<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Dto;

/**
 * One field an add-on declared on the shop's products, orders or customers, as the admin builds its input from. In a
 * script: `lead_time: number { label: "Lead time", help: "Days to make it", required: true, filter: true }`.
 */
final readonly class FieldSpec
{
    /** The most a list or map field holds, as JSON. */
    public const int MOST_BYTES = 65536;
    /** The most characters of a text field, unless its declaration says fewer or more. */
    public const int LONGEST_TEXT = 2000;

    /**
     * @param list<string> $of       the choices of a `choice`
     * @param bool         $readonly shown in the admin, written by the add-on only
     * @param bool         $filter   a product field shoppers filter the catalogue by: its values go into the search index
     * @param bool         $column   a column of the export, and of the import for a product
     * @param string|null  $written  the label as the declaration writes it, where $label is translated (design 57)
     * @param bool         $shown    on the record's screen and in the staff's REST answers
     * @param bool         $themes   given to the templates that show the record
     */
    public function __construct(
        public string $name,
        public string $kind,
        public string $label,
        public ?string $help,
        public bool $required,
        public mixed $default,
        public array $of,
        public bool $readonly,
        public bool $filter,
        public bool $column,
        public ?string $written = null,
        public bool $shown = true,
        public bool $themes = true,
    ) {}

    /** The label as declared, in every language: what names the field's facet in the search index. */
    public function declaredLabel(): string
    {
        return $this->written ?? $this->label;
    }

    /** A value of the field as one cell of a file or one line of a template: lists and maps as JSON, yes and no for a boolean. */
    public function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $this->kind === 'boolean' => (bool) $value ? 'yes' : 'no',
            \is_string($value) => $value,
            \is_array($value) && isset($value['$ref']) => \is_scalar($value['id'] ?? null) ? (string) $value['id'] : '',
            // A number as JSON writes it, the same on every server.
            default => (string) json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
        };
    }
}
