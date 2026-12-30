<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * One field an extension declares on the shop's products, orders or customers: `lead_time: number { label: "Lead time",
 * help: "Days to make it", required: true, filter: true }`.
 */
final readonly class DeclaredField
{
    /**
     * @param string               $kept    what the store and the shop's screens call it: its name, but for one the
     *                                      store does not take (StoredValues::names())
     * @param array<string, mixed> $options
     */
    private function __construct(
        public string $name,
        public string $kept,
        public string $kind,
        public array $options,
    ) {}

    /**
     * @param array<string, array{string, array<string, mixed>}> $declared as ObjectDefinitions reads them
     *
     * @return array<string, self> by name
     */
    public static function all(array $declared): array
    {
        $fields = [];
        foreach (StoredValues::names(array_keys($declared)) as $name => $kept) {
            $fields[$name] = new self($name, $kept, ...$declared[$name]);
        }

        return $fields;
    }

    /** Its label as written, in every language. */
    public function label(): string
    {
        $label = $this->options['label'] ?? null;

        return \is_string($label) && trim($label) !== '' ? $label : ucfirst(str_replace('_', ' ', $this->name));
    }

    /** Whether it is a column of the exports. */
    public function column(): bool
    {
        return ($this->options['column'] ?? true) !== false;
    }

    /** Whether only the extension's scripts write it. */
    public function isReadonly(): bool
    {
        return ($this->options['readonly'] ?? false) === true;
    }

    /**
     * As the shop has it: to keep, and with $word and $check to show and change too.
     *
     * @param (\Closure(string): string)|null $word  the declared words in the language shown
     * @param (\Closure(mixed): mixed)|null   $check a value typed on the record's screen, as the store takes it
     * @param string|null                     $required what one that must be given says when it has no help
     */
    public function on(ShopRecord $record, ?\Closure $word = null, ?\Closure $check = null, ?string $required = null): RecordField
    {
        $word ??= static fn(string $text): string => $text;
        $help = $this->options['help'] ?? null;
        $of = array_map(ObjectDefinitions::word(...), array_values(\is_array($this->options['of'] ?? null) ? $this->options['of'] : []));
        $kind = match (true) {
            $this->kind === 'choice' && $of !== [] => Kind::Choice,
            // The screen takes a record's number.
            \in_array($this->kind, ObjectDefinitions::REFERENCES, true) => Kind::Number,
            default => StoredValues::kind($this->kind),
        };

        return new RecordField(
            $record,
            $this->kept,
            $kind,
            trim($word($this->label())) === '' ? $this->label() : $word($this->label()),
            of: $kind === Kind::Choice ? $of : [],
            shown: true,
            edited: !$this->isReadonly(),
            themes: true,
            filter: ($this->options['filter'] ?? false) === true && $record === ShopRecord::Product && $kind !== Kind::Map && $kind !== Kind::Date ? $this->label() : null,
            help: match (true) {
                \is_string($help) && $help !== '' => $word($help),
                ($this->options['required'] ?? false) === true => $required,
                default => null,
            },
            default: $this->default($check),
            check: $check,
            column: $this->column(),
            longest: StoredValues::longest($this->options),
            shared: ($this->options['shared'] ?? false) === true && !\in_array($this->kind, ['list', 'map', ...ObjectDefinitions::REFERENCES], true),
        );
    }

    /** @param (\Closure(mixed): mixed)|null $check */
    private function default(?\Closure $check): mixed
    {
        try {
            return $check === null ? null : $check(ObjectDefinitions::default($this->options));
        } catch (\InvalidArgumentException) {
            // One the field does not take: shown empty, as the extension's own mistake keeps no screen shut.
            return null;
        }
    }

    /** A value as a script reads it, as one cell of a file: lists and maps as JSON, yes and no for a boolean. */
    public function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $this->kind === 'boolean' => (bool) $value ? 'yes' : 'no',
            \in_array($this->kind, ObjectDefinitions::REFERENCES, true) && \is_array($value) => \is_scalar($value['id'] ?? null) ? (string) $value['id'] : '',
            \is_string($value) => $value,
            $this->kind === 'money' => Ops::text($value),
            // A number as JSON writes it, the same on every server.
            default => (string) json_encode(Ops::plain($value), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
        };
    }
}
