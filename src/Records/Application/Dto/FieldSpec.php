<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Dto;

use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Records\Domain\AddOnField;

/** One field an add-on declared on the shop's products, orders or customers, as the admin builds its input from. */
final readonly class FieldSpec
{
    /** The most a list or map field holds, as JSON. */
    public const int MOST_BYTES = 65536;
    /** The most characters of a text field, unless its declaration says fewer or more. */
    public const int LONGEST_TEXT = 2000;

    public string $name;
    public string $label;
    public ?string $help;
    /** @var list<string> the choices of a `choice` */
    public array $of;
    /** Shown in the admin, written by the add-on only. */
    public bool $readonly;
    /** Whether shoppers filter the catalogue by it: its values go into the search index. */
    public bool $filter;
    /** Whether it is a column of the exports. */
    public bool $column;
    /** On the record's screen and in the staff's REST answers. */
    public bool $shown;
    /** Given to the templates that show the record. */
    public bool $themes;
    /** Read by other add-ons. */
    public bool $shared;

    /**
     * @param string $kind    as the store and the shop's screens call it (PluginValues::kind())
     * @param mixed  $default as the store keeps it
     */
    public function __construct(
        private RecordField $field,
        public string $kind,
        public mixed $default = null,
    ) {
        $this->name = $field->name;
        $this->label = $field->title;
        $this->help = $field->help;
        $this->of = $field->of;
        $this->readonly = !$field->edited;
        $this->filter = $field->filter !== null;
        $this->column = $field->column;
        $this->shown = $field->shown || $field->edited;
        $this->themes = $field->themes;
        $this->shared = $field->shared;
    }

    public function declared(): RecordField
    {
        return $this->field;
    }

    /** What names the field's facet in the search index, in every language. */
    public function declaredLabel(): string
    {
        return $this->field->filter ?? $this->label;
    }

    /** A value of the field as one cell of a file or one option of a filter: lists and maps as JSON, yes and no for a boolean. */
    public function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $this->kind === 'boolean' => (bool) $value ? 'yes' : 'no',
            \is_string($value) => $value,
            \is_array($value) && $this->kind === 'money' => \is_string($value[AddOnField::MONEY] ?? null) ? $value[AddOnField::MONEY] : '',
            // A number as JSON writes it, the same on every server.
            default => (string) json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
        };
    }
}
