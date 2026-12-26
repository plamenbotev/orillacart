<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Catalog\ImportsProductColumn;
use OrillaCart\Extension\Catalog\ProductItem;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Order\OrderColumn;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCartExtensions\Packages\Application\DeclaredField;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\ExtensionFields;
use OrillaCartExtensions\Packages\Application\ExtensionRecords;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * A field an extension declares on products or orders as a column of the export, `x_<extension>_<field>`, named
 * by the field's label: `fields on product { lead_time: number { label: "Lead time" } }` is the column "Lead
 * time" of the products file. A product's column imports too: a cell changes the field, an empty one clears
 * it, and a cell the field does not take is reported with the row, as one that
 * would change a field only the extension writes is. A field with `column: false` has none.
 */
final readonly class ScriptedFieldColumn implements ImportsProductColumn, OrderColumn
{
    private const int LONGEST_ID = 40;

    public function __construct(
        private LoadedPackage $extension,
        private ShopRecord $record,
        private DeclaredField $field,
        private ExtensionRecords $records,
        private ExtensionFields $fields,
    ) {}

    public function id(): string
    {
        return self::idOf($this->extension->slug, $this->field->name);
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
        return $this->extension->word($this->field->label());
    }

    public function value(OrderSummary|ProductItem $row): string
    {
        if ($row instanceof ProductItem && $row->variationId !== null) {
            // The field is the product's: its variations' rows leave the cell empty, as the shop's own product columns do.
            return '';
        }

        return $this->field->text($this->records->fields($this->extension->slug, $this->record, $row instanceof ProductItem ? $row->productId : $row->number)[$this->field->name] ?? null);
    }

    public function import(ProductItem $item, string $value): void
    {
        if ($item->variationId !== null) {
            return;
        }
        if ($this->field->isReadonly()) {
            // A file exported before and brought back says what stands there, which changes nothing.
            if (trim($value) !== trim($this->value($item))) {
                throw new \InvalidArgumentException(\sprintf('The field "%s" is written by the extension only.', $this->field->label()));
            }

            return;
        }
        $parsed = $this->fields->parse($this->field, $value);
        try {
            $this->records->setField($this->extension->slug, $this->record, $item->productId, $this->field->name, $parsed);
        } catch (ScriptError $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }
}
