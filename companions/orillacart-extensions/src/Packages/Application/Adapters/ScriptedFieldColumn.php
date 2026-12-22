<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Adapters;

use OrillaCart\Extension\Catalog\ImportsProductColumn;
use OrillaCart\Extension\Catalog\ProductItem;
use OrillaCart\Extension\Order\OrderColumn;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCart\Packages\Application\Dto\FieldSection;
use OrillaCart\Packages\Application\Dto\FieldSpec;
use OrillaCart\Packages\Application\ExtensionFields;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * A field an extension declares on products or orders as a column of the export, `x_<extension>_<field>`, named
 * by the field's label: `fields on product { lead_time: number { label: "Lead time" } }` is the column "Lead
 * time" of the products file. A product's column imports too: a cell changes the field, an empty one clears
 * it, and a cell the field does not take is reported with the row. A field with `column: false` has none.
 */
final readonly class ScriptedFieldColumn implements ImportsProductColumn, OrderColumn
{
    private const int LONGEST_ID = 40;

    public function __construct(
        private string $owner,
        private FieldSection $section,
        private FieldSpec $field,
        private ObjectStore $store,
        private Transactions $transactions,
        private ExtensionFields $fields,
    ) {}

    public function id(): string
    {
        return self::idOf($this->section->extension, $this->field->name);
    }

    /**
     * x_<extension>_<field> where that names one field only: as long as an id may be, and of an extension with no
     * underscore in its name (x_a_b_c is a's b_c, never a_b's c). Any other ends in a part of its own, so two
     * fields never share a column.
     */
    public static function idOf(string $extension, string $field): string
    {
        $plain = 'x_' . $extension . '_' . $field;
        if (\strlen($plain) <= self::LONGEST_ID && !str_contains($extension, '_')) {
            return $plain;
        }

        return rtrim(substr($plain, 0, self::LONGEST_ID - 9), '_') . '_' . substr(md5($extension . "\0" . $field), 0, 8);
    }

    public function label(): string
    {
        return $this->field->label;
    }

    public function value(OrderSummary|ProductItem $row): string
    {
        if ($row instanceof ProductItem) {
            // The field is the product's: its variations' rows leave the cell empty, as the shop's own product columns do.
            return $row->variationId !== null ? '' : ExtensionFields::text($this->field, $this->store->fieldValue(RecordOwner::script($this->section->extension), $this->owner, $row->productId, $this->field->name));
        }

        return ExtensionFields::text($this->field, $this->store->fieldValue(RecordOwner::script($this->section->extension), $this->owner, $row->number, $this->field->name));
    }

    public function import(ProductItem $item, string $value): void
    {
        if ($item->variationId !== null) {
            return;
        }
        $parsed = $this->fields->parse($this->section, $this->field, $value);
        // An import saves its row in a transaction already; this one is a savepoint in it, and keeps a caller that
        // has none from saving outside one.
        $this->transactions->run(fn() => $this->store->setField(RecordOwner::script($this->section->extension), $this->owner, $item->productId, $this->field->name, $parsed));
    }
}
