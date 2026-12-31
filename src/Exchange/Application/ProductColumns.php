<?php

declare(strict_types=1);

namespace OrillaCart\Exchange\Application;

use OrillaCart\Catalog\Application\Dto\AttributeView;
use OrillaCart\Catalog\Application\Dto\OptionView;
use OrillaCart\Catalog\Application\Dto\SaleView;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Exchange\Application\Dto\Column;
use OrillaCart\Exchange\Application\Dto\ProductRow;
use OrillaCart\Extension\Catalog\ProductColumn;
use OrillaCart\Inventory\Application\StockroomService;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Psr\Log\LoggerInterface;

/**
 * The columns of the products file: the shop's own, a stock column for each stockroom (stock_ID), then the
 * add-ons' (ProductColumn). The file names them by id, as the import reads them. Categories, brands and tags are
 * written as TermNames writes them, so a name with a "|" or a ">" comes back as it went. A product's row leaves its
 * variations' columns empty and the other way round; a variation's empty value follows its product.
 */
final readonly class ProductColumns
{
    public const string STOCK = 'stock_';

    public function __construct(
        private InstalledExtensions $extensions,
        private StockroomService $stockrooms,
        private LoggerInterface $logger,
        private NamedGroups $groups,
    ) {}

    /**
     * @return list<Column<ProductRow>>
     */
    public function own(): array
    {
        $bool = static fn(bool $value): string => $value ? 'yes' : 'no';
        $sale = static fn(ProductRow $row): ?SaleView => $row->variation === null ? $row->product->sale : $row->variation->sale;
        $taxGroup = $this->groups->taxGroupNames();
        $shippingClass = $this->groups->shippingClassNames();
        $maker = $this->groups->makerNames();
        $columns = [
            new Column('id', 'Product ID', static fn(ProductRow $row): string => (string) $row->product->id),
            new Column('variation_id', 'Variation ID', static fn(ProductRow $row): string => $row->variation === null ? '' : (string) $row->variation->id),
            new Column('name', 'Name', static fn(ProductRow $row): string => $row->variation === null ? $row->product->name : $row->product->name . ' – ' . $row->variation->label, true),
            new Column('type', 'Type', self::productOnly(static fn(ProductRow $row): string => $row->product->type), true),
            new Column('status', 'Status', self::productOnly(static fn(ProductRow $row): string => $row->post->status), true),
            new Column('sku', 'SKU', self::either(static fn(ProductRow $row): string => $row->product->sku ?? '', static fn(ProductRow $row): string => $row->variation->sku ?? ''), true),
            new Column('price', 'Price', self::either(static fn(ProductRow $row): string => $row->product->price, static fn(ProductRow $row): string => $row->variation->price ?? ''), true),
            new Column('sale_price', 'Sale price', static fn(ProductRow $row): string => $sale($row)->price ?? '', true),
            new Column('sale_from', 'Sale from', static fn(ProductRow $row): string => $sale($row)?->from?->format(\DATE_ATOM) ?? '', true),
            new Column('sale_until', 'Sale until', static fn(ProductRow $row): string => $sale($row)?->until?->format(\DATE_ATOM) ?? '', true),
            new Column('stock_mode', 'Stock', self::either(static fn(ProductRow $row): string => $row->product->stockMode, static fn(ProductRow $row): string => $row->variation->stockMode ?? ''), true),
            new Column('backorders', 'Backorders', self::either(static fn(ProductRow $row): string => $row->product->backorders, static fn(ProductRow $row): string => $row->variation->backorders ?? ''), true),
            new Column('backorder_limit', 'Owe at most', self::either(static fn(ProductRow $row): string => self::number($row->product->backorderLimit), static fn(ProductRow $row): string => self::number($row->variation?->backorderLimit)), true),
            new Column('low_stock_threshold', 'Low stock at', self::either(static fn(ProductRow $row): string => self::number($row->product->lowStockThreshold), static fn(ProductRow $row): string => self::number($row->variation?->lowStockThreshold)), true),
            new Column('weight', 'Weight', self::either(static fn(ProductRow $row): string => $row->product->weight ?? '', static fn(ProductRow $row): string => $row->variation->weight ?? ''), true),
            new Column('length', 'Length', self::either(static fn(ProductRow $row): string => $row->product->length ?? '', static fn(ProductRow $row): string => $row->variation->length ?? ''), true),
            new Column('width', 'Width', self::either(static fn(ProductRow $row): string => $row->product->width ?? '', static fn(ProductRow $row): string => $row->variation->width ?? ''), true),
            new Column('height', 'Height', self::either(static fn(ProductRow $row): string => $row->product->height ?? '', static fn(ProductRow $row): string => $row->variation->height ?? ''), true),
            new Column('taxable', 'Taxable', self::productOnly(static fn(ProductRow $row): string => $bool($row->product->taxable)), true),
            new Column('tax_code', 'Tax code', self::productOnly(static fn(ProductRow $row): string => $row->product->taxCode ?? ''), true),
            new Column('tax_group', 'Tax group', self::productOnly(static fn(ProductRow $row): string => $taxGroup($row->product->taxGroupId)), true),
            new Column('shipping_class', 'Shipping class', self::productOnly(static fn(ProductRow $row): string => $shippingClass($row->product->shippingClassId)), true),
            new Column('price_visibility', 'Who sees the price', self::productOnly(static fn(ProductRow $row): string => $row->product->priceVisibility), true),
            new Column('download_limit', 'Download limit', self::productOnly(static fn(ProductRow $row): string => self::number($row->product->downloadLimit)), true),
            new Column('download_expiry_days', 'Days to download', self::productOnly(static fn(ProductRow $row): string => self::number($row->product->downloadExpiryDays)), true),
            new Column('gtin', 'Barcode', self::either(static fn(ProductRow $row): string => $row->post->barcode, static fn(ProductRow $row): string => $row->variation->barcode ?? ''), true),
            new Column('mpn', 'Part number', self::either(static fn(ProductRow $row): string => $row->post->partNumber, static fn(ProductRow $row): string => $row->variation->partNumber ?? ''), true),
            new Column('no_barcode', 'Has no barcode', self::productOnly(static fn(ProductRow $row): string => $bool($row->product->noBarcode)), true),
            new Column('customs_code', 'Customs code', self::productOnly(static fn(ProductRow $row): string => $row->product->customsCode ?? ''), true),
            new Column('origin_country', 'Made in', self::productOnly(static fn(ProductRow $row): string => $row->product->originCountry ?? ''), true),
            new Column('customs_description', 'Customs description', self::productOnly(static fn(ProductRow $row): string => $row->product->customsDescription ?? ''), true),
            new Column('maker', 'Maker', self::productOnly(static fn(ProductRow $row): string => $maker($row->product->makerId)), true),
            new Column('responsible', 'Responsible person in the EU', self::productOnly(static fn(ProductRow $row): string => $maker($row->product->responsibleId)), true),
            new Column('safety_exemption', 'Not covered by product safety', self::productOnly(static fn(ProductRow $row): string => $row->product->safetyExemption ?? ''), true),
            new Column('safety_warnings', 'Safety warnings', self::productOnly(static fn(ProductRow $row): string => $row->post->warnings), true),
            new Column('safety_files', 'Safety files', self::productOnly(static fn(ProductRow $row): string => TermNames::list($row->post->safetyFiles)), true),
            new Column('purchasable', 'Purchasable', self::productOnly(static fn(ProductRow $row): string => $bool($row->product->purchasable)), true),
            new Column('featured', 'Featured', self::productOnly(static fn(ProductRow $row): string => $bool($row->product->featured)), true),
            new Column('categories', 'Categories', self::productOnly(static fn(ProductRow $row): string => TermNames::paths($row->post->categories)), true),
            new Column('brands', 'Brands', self::productOnly(static fn(ProductRow $row): string => TermNames::list($row->post->brands)), true),
            new Column('tags', 'Tags', self::productOnly(static fn(ProductRow $row): string => TermNames::list($row->post->tags)), true),
            new Column('short_description', 'Short description', self::productOnly(static fn(ProductRow $row): string => $row->post->shortDescription), true),
            new Column('description', 'Description', self::productOnly(static fn(ProductRow $row): string => $row->post->description), true),
            new Column('options', 'Options', self::either(
                static fn(ProductRow $row): string => implode(TermNames::LIST, array_map(static fn(AttributeView $attribute): string => $attribute->name . ': ' . implode(', ', array_map(static fn(OptionView $option): string => $option->name, $attribute->options)), $row->product->attributes)),
                static fn(ProductRow $row): string => $row->variation->label ?? '',
            )),
        ];
        foreach ($this->stockrooms->stockrooms() as $room) {
            $id = $room->id;
            $columns[] = new Column(self::STOCK . $id, 'Stock: ' . $room->name, static fn(ProductRow $row): string => isset($row->levels[$id]) ? (string) $row->levels[$id] : '', true);
        }

        return $columns;
    }

    /**
     * The shop's columns and the add-ons', by id.
     *
     * @return array<string, Column<ProductRow>|ProductColumn>
     */
    public function all(): array
    {
        $columns = [];
        foreach ($this->own() as $column) {
            $columns[$column->id] = $column;
        }
        foreach ($this->extensions->productColumns() as $column) {
            if (isset($columns[$column->id()]) || str_starts_with($column->id(), self::STOCK)) {
                $this->logger->error('An add-on\'s product column uses the id "{id}", which is the shop\'s own. It is left out.', ['id' => $column->id()]);
                continue;
            }
            $columns[$column->id()] = $column;
        }

        return $columns;
    }

    /**
     * A product's value; empty on its variations' rows.
     *
     * @param \Closure(ProductRow): string $value
     *
     * @return \Closure(ProductRow): string
     */
    private static function productOnly(\Closure $value): \Closure
    {
        return static fn(ProductRow $row): string => $row->variation === null ? $value($row) : '';
    }

    /**
     * @param \Closure(ProductRow): string $product   on a product's row
     * @param \Closure(ProductRow): string $variation on a variation's
     *
     * @return \Closure(ProductRow): string
     */
    private static function either(\Closure $product, \Closure $variation): \Closure
    {
        return static fn(ProductRow $row): string => $row->variation === null ? $product($row) : $variation($row);
    }

    private static function number(?int $value): string
    {
        return $value === null ? '' : (string) $value;
    }
}
