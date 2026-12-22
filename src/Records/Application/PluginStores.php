<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Application\Plugin\PluginStore;
use OrillaCart\Records\Application\Plugin\PluginValues;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Persistence\Transactions;

/** The PHP plugins' part of the store: a store for each, and the fields they declare, for the shop to show and save. */
final readonly class PluginStores implements DeclaresFields, NamesOwners
{
    /** A moment as the screen's control sends one, or with its own zone. */
    private const string MOMENT = '/\A(\d{4}-\d{2}-\d{2})[T ]\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})?\z/';

    public function __construct(
        private InstalledExtensions $extensions,
        private ObjectStore $store,
        private RecordFieldWriting $writing,
        private Accounts $accounts,
        private Transactions $transactions,
        private ShopCalendar $calendar,
    ) {}

    /** @throws \LogicException for a mistake in the declaration */
    public function open(StoreDeclaration $declaration): Store
    {
        return new PluginStore($declaration, $this->store, $this->writing, $this->accounts, $this->transactions);
    }

    public function names(): array
    {
        $names = [];
        foreach ($this->extensions->stores() as $declaration) {
            $names[RecordOwner::plugin($declaration->name)->key()] = $declaration->title;
        }

        return $names;
    }

    public function sections(string $kind): array
    {
        $sections = [];
        foreach ($this->extensions->stores() as $declaration) {
            $fields = array_values(array_filter($declaration->fields, static fn(RecordField $field): bool => $field->on->value === $kind));
            if ($fields !== []) {
                $sections[] = new FieldSection(RecordOwner::plugin($declaration->name), $declaration->title, array_map(self::spec(...), $fields));
            }
        }

        return $sections;
    }

    public function checked(FieldSection $section, FieldSpec $field, mixed $value): mixed
    {
        $kind = match ($field->kind) {
            'boolean' => Kind::Bool,
            'datetime' => Kind::Date,
            default => Kind::from($field->kind),
        };
        if ($kind === Kind::Date && $value !== null) {
            $value = $this->moment($field, $value);
        }
        try {
            return PluginValues::kept($field->label, $kind, $field->of, $value);
        } catch (RecordRefused $e) {
            throw new RecordRefused($e->text, 'orillacart_invalid_extension_field', $e);
        }
    }

    private static function spec(RecordField $field): FieldSpec
    {
        return new FieldSpec(
            name: $field->name,
            kind: PluginValues::kind($field->kind),
            label: $field->title,
            help: null,
            required: false,
            default: null,
            of: $field->of,
            readonly: !$field->edited,
            filter: $field->filter !== null,
            // An add-on's columns are its own to register (Registry::productColumn(), orderColumn()).
            column: false,
            written: $field->filter,
            shown: $field->shown || $field->edited,
            themes: $field->themes,
        );
    }

    /** A moment from the record's screen: the shop's time, unless it names its own zone. */
    private function moment(FieldSpec $field, mixed $value): \DateTimeImmutable
    {
        $refused = new RecordRefused('The field "%s" takes a date and a time.', 'orillacart_invalid_extension_field', values: [$field->label]);
        if (!\is_string($value) || preg_match(self::MOMENT, $value, $parts) !== 1) {
            throw $refused;
        }
        try {
            $day = ShopTime::day($parts[1], new \DateTimeZone('UTC'));
            $moment = ShopTime::moment($value, $this->calendar->timezone());
        } catch (\Exception) {
            throw $refused;
        }

        // PHP reads 30 February as 2 March.
        return $day->format('Y-m-d') === $parts[1] ? $moment : throw $refused;
    }
}
