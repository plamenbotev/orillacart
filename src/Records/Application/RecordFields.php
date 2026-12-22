<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Extension\ExtensionFieldValues;
use Psr\Log\LoggerInterface;

/**
 * The fields the active add-ons declare on the shop's products, orders and customers, for the shop's own screens: what
 * is declared, as the admin builds its "Extensions" section from; the values of a record by add-on, as the REST views
 * show them under `extensions.<id>` and the templates under `ext.<id>`; and a save from the admin.
 */
final class RecordFields implements ExtensionFieldValues
{
    /** The REST path's plural and the kind it names. */
    public const array KINDS = ['products' => 'product', 'orders' => 'order', 'customers' => 'customer'];

    /** @var array<string, true> the names already said to be taken twice */
    private array $clashes = [];

    /** @param iterable<DeclaresFields> $sources */
    public function __construct(
        private readonly iterable $sources,
        private readonly ObjectStore $store,
        private readonly RecordFieldWriting $writing,
        private readonly ShopCalendar $calendar,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * What the add-ons declare on one of the shop's kinds, one section per add-on that declares anything.
     *
     * @return list<FieldSection>
     */
    public function declared(string $kind): array
    {
        return array_column($this->bySource($kind), 1);
    }

    /**
     * The same for the record's screen: only the fields staff may see.
     *
     * @return list<FieldSection>
     */
    public function shown(string $kind): array
    {
        return array_values(array_filter(array_map(static fn(FieldSection $section): ?FieldSection => $section->only(static fn(FieldSpec $field): bool => $field->shown), $this->declared($kind))));
    }

    /**
     * The fields staff may see on one record, by add-on: each its default where nothing was set. Empty when no add-on
     * shows fields on the kind.
     *
     * @return array<string, array<string, mixed>>
     */
    public function of(string $owner, int $id): array
    {
        return $this->values($owner, [$id], $this->shown($owner))[$id] ?? [];
    }

    /**
     * The fields the templates that show the record may print, by add-on.
     *
     * @return array<string, array<string, mixed>>
     */
    public function forThemes(string $kind, int $id): array
    {
        $sections = array_values(array_filter(array_map(static fn(FieldSection $section): ?FieldSection => $section->only(static fn(FieldSpec $field): bool => $field->themes), $this->declared($kind))));

        return $this->values($kind, [$id], $sections)[$id] ?? [];
    }

    /**
     * The fields of many records, read in one query per add-on.
     *
     * @param list<int>          $ids
     * @param list<FieldSection> $sections of declared(), with the fields asked for
     *
     * @return array<int, array<string, array<string, mixed>>> by record id, then add-on, then field
     */
    public function values(string $kind, array $ids, array $sections): array
    {
        $values = array_fill_keys($ids, []);
        foreach ($sections as $section) {
            $stored = $ids === [] ? [] : $this->store->fieldsOfMany($section->owner(), $kind, $ids);
            foreach ($ids as $id) {
                $fields = [];
                foreach ($section->fields as $field) {
                    $fields[$field->name] = \array_key_exists($field->name, $stored[$id] ?? []) ? $this->given($field, $stored[$id][$field->name]) : $field->default;
                }
                $values[$id][$section->extension] = $fields;
            }
        }

        return $values;
    }

    /**
     * Writes the fields given from the record's screen, each checked by whoever declared it; null clears one. A field
     * staff may not see is not told of, and one marked readonly is the add-on's to write.
     *
     * @param array<string, mixed> $values by field
     *
     * @return array<string, mixed> the add-on's fields on the record afterwards, as staff see them
     *
     * @throws RecordRefused
     * @throws CustomerNotFound
     */
    public function save(string $kind, int $id, string $addOn, array $values): array
    {
        [$source, $section] = array_find($this->bySource($kind), static fn(array $one): bool => $one[1]->extension === $addOn) ?? [null, null];
        $section = $section?->only(static fn(FieldSpec $field): bool => $field->shown);
        if ($source === null || $section === null) {
            throw new RecordRefused('No enabled extension "%s" declares fields on %s.', 'orillacart_unknown_extension_fields', values: [$addOn, $kind]);
        }
        $checked = [];
        $filters = false;
        foreach ($values as $name => $value) {
            $field = $section->field((string) $name) ?? throw new RecordRefused('The extension "%s" declares no field "%s" on %s.', 'orillacart_unknown_extension_field', values: [$addOn, $name, $kind]);
            if ($field->readonly) {
                throw new RecordRefused('The field "%s" is written by the extension only.', 'orillacart_readonly_extension_field', values: [$field->label]);
            }
            $checked[$field->name] = $source->checked($section, $field, $value);
            $filters = $filters || $field->filter;
        }
        // Every field checked first, then all of them saved, or none.
        $this->writing->write($section->owner(), $kind, $id, $checked, $filters);

        return $this->values($kind, [$id], [$section])[$id][$addOn] ?? [];
    }

    /** A moment in the shop's zone, as its screens and templates show one; anything else as it is kept. */
    private function given(FieldSpec $field, mixed $value): mixed
    {
        if ($field->kind !== 'datetime' || !\is_string($value)) {
            return $value;
        }

        return ShopTime::kept($value)->setTimezone($this->calendar->timezone())->format(\DATE_ATOM);
    }

    /**
     * The sections with who declared each. A script extension and a plugin may have one name, and their data never
     * meets; but what is told of outside is told by the name, so there the plugin has it.
     *
     * @return list<array{DeclaresFields, FieldSection}>
     */
    private function bySource(string $kind): array
    {
        $plugins = [];
        $scripts = [];
        foreach ($this->sources as $source) {
            foreach ($source->sections($kind) as $section) {
                if ($section->owner()->isScript) {
                    $scripts[$section->extension] = [$source, $section];
                } else {
                    $plugins[$section->extension] = [$source, $section];
                }
            }
        }
        foreach (array_keys(array_intersect_key($scripts, $plugins)) as $name) {
            if (!isset($this->clashes[$name])) {
                $this->clashes[$name] = true;
                $this->logger->warning('A plugin and a script extension are both called "{name}": the shop shows the plugin\'s fields, and the script extension\'s are left out of its screens, answers and templates. Turn one of them off.', ['name' => $name]);
            }
        }

        return array_values($plugins + $scripts);
    }
}
