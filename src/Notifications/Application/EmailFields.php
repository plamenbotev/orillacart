<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\EmailValueView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Application\RecordFields;

/**
 * The fields extensions keep on the order, the customer or the product an email is about, as values its texts may name:
 * {order.courier.note} is the field "note" of the extension "courier" on the order (design 90). Those an extension gives
 * to templates, and only what is written in a line: no lists and no maps.
 */
final readonly class EmailFields
{
    private const array KINDS = ['text', 'choice', 'int', 'number', 'money', 'boolean', 'date', 'datetime'];

    public function __construct(private RecordFields $fields) {}

    /**
     * @param list<string> $records "order", "customer", "product"
     *
     * @return list<EmailValueView>
     */
    public function declared(array $records): array
    {
        $values = [];
        foreach ($records as $record) {
            foreach ($this->fields->declared($record) as $section) {
                foreach ($section->fields as $field) {
                    if (self::given($field)) {
                        $values[] = new EmailValueView("{$record}.{$section->extension}.{$field->name}", $field->label, $section->name);
                    }
                }
            }
        }

        return $values;
    }

    /**
     * The fields named, with their values: null for one that is not set, or of an extension the shop has no more.
     *
     * @param list<string>         $names   "order.courier.note"
     * @param array<string, mixed> $context what the email is written with
     *
     * @return list<array{kind: string, value: mixed}> in the order of the names
     */
    public function of(array $names, array $context): array
    {
        $byRecord = [];
        foreach ($names as $name) {
            $record = explode('.', $name)[0];
            $byRecord[$record] ??= $this->values($record, self::id($record, $context));
        }

        return array_map(static fn(string $name): array => $byRecord[explode('.', $name)[0]][$name] ?? ['kind' => 'text', 'value' => null], $names);
    }

    /**
     * The fields named of the products an order holds, where they are set, for its items in an email.
     *
     * @param list<string> $names "product.courier.fragile"
     *
     * @return array<int, list<array{label: string, kind: string, value: mixed}>> by product
     */
    public function ofItems(array $names, OrderView $order): array
    {
        $products = array_values(array_unique(array_filter(array_map(static fn(OrderLineView $line): int => $line->productId, $order->lines), static fn(int $id): bool => $id > 0)));
        if ($names === [] || $products === []) {
            return [];
        }
        $shown = [];
        foreach ($this->valuesOf('product', $products) as $id => $values) {
            foreach ($names as $name) {
                if (isset($values[$name]['value']) && $values[$name]['value'] !== '') {
                    $shown[$id][] = $values[$name];
                }
            }
        }

        return $shown;
    }

    /** @return array<string, array{label: string, kind: string, value: mixed}> */
    private function values(string $record, ?int $id): array
    {
        return $id === null ? [] : $this->valuesOf($record, [$id])[$id] ?? [];
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, array<string, array{label: string, kind: string, value: mixed}>> by record, then by name
     */
    private function valuesOf(string $record, array $ids): array
    {
        $sections = array_values(array_filter(array_map(static fn(FieldSection $section): ?FieldSection => $section->only(self::given(...)), $this->fields->declared($record))));
        if ($sections === []) {
            return [];
        }
        $kept = $this->fields->values($record, $ids, $sections);
        $values = [];
        foreach ($ids as $id) {
            foreach ($sections as $section) {
                foreach ($section->fields as $field) {
                    $values[$id]["{$record}.{$section->extension}.{$field->name}"] = ['label' => $field->label, 'kind' => $field->kind, 'value' => $kept[$id][$section->extension][$field->name] ?? null];
                }
            }
        }

        return $values;
    }

    /**
     * The record the email is about, by its kind: "order", "customer", "product".
     *
     * @param array<string, mixed> $context what the email is written with
     */
    public static function id(string $record, array $context): ?int
    {
        $order = $context['order'] ?? null;
        $id = match ($record) {
            'order' => $order instanceof OrderView ? $order->number : null,
            'customer' => $context['customer_id'] ?? ($order instanceof OrderView ? $order->customerId : null),
            'product' => $context['product_id'] ?? null,
            default => null,
        };

        return \is_int($id) ? $id : null;
    }

    private static function given(FieldSpec $field): bool
    {
        return $field->themes && \in_array($field->kind, self::KINDS, true);
    }
}
