<?php

declare(strict_types=1);

namespace OrillaCart\Exchange\Application;

use OrillaCart\Catalog\Application\AmountText;
use OrillaCart\Catalog\Application\Dto\ProductPost;
use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\Dto\ProductView;
use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Application\Dto\SaleView;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\SaveSale;
use OrillaCart\Catalog\Application\Dto\SaveVariation;
use OrillaCart\Catalog\Application\Dto\VariationView;
use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Catalog\Domain\Backorders;
use OrillaCart\Catalog\Domain\Barcode;
use OrillaCart\Catalog\Domain\PriceVisibility;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\SafetyExemption;
use OrillaCart\Exchange\Application\Dto\Column;
use OrillaCart\Exchange\Application\Dto\ProductRow;
use OrillaCart\Exchange\Application\Dto\ReadRow;
use OrillaCart\Exchange\Domain\ExchangeRuleViolation;
use OrillaCart\Extension\Catalog\ImportsProductColumn;
use OrillaCart\Extension\Catalog\ProductColumn;
use OrillaCart\Inventory\Application\Dto\ChangeStockLevel;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Inventory\Application\Dto\StockNote;
use OrillaCart\Inventory\Application\StockService;
use OrillaCart\Inventory\Domain\StockReason;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Domain\TaxCode;
use OrillaCart\Shared\Files\CsvFile;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Imports one row of a products file. The row finds its product by variation_id, id or SKU, in that order, and
 * changes only the columns the file has: an empty cell clears what may be empty (a SKU, a sale, a measure, a
 * stockroom's level) and keeps what may not (a price, a name). A row that finds nothing adds a product, which
 * needs a name and a price; variations are made on the product's screen, and a row only changes them. Add-ons'
 * importable columns save their value once the shop saved the row. Every cell is read before anything is written
 * (read(), then apply()), and a row's writes are one transaction, so a refused row changes nothing; a new
 * product's post stays a draft until its details are saved, and goes again when they are refused. Amounts are
 * read as AmountText reads them ("1,299" is refused as ambiguous), and lists of terms as TermNames writes them. Stock changes only in the stockrooms the file has a column of; the backorders an
 * item owes (a level below zero, as the export writes it) stay as they are unless the cell changes them, which
 * is refused. Dates without an offset are the shop's.
 */
final readonly class ProductRows
{
    public const array STATUSES = ['publish', 'draft', 'pending', 'private'];

    public function __construct(
        private ProductService $products,
        private ProductLookup $lookup,
        private ProductPosts $posts,
        private StockService $stock,
        private ProductColumns $columns,
        private ShopCalendar $calendar,
        private Transactions $transactions,
        private NamedGroups $groups,
    ) {}

    /**
     * Reads the row and imports it, all of its writes in one transaction: a row refused part way changes nothing.
     *
     * @param array<string, string>                                     $row     the row's cells by column id, as the file has them
     * @param array<string, Column<ProductRow>|ProductColumn>|null $columns the file's columns, ProductColumns::all(), built once for many rows
     *
     * @return array{bool, ?string, int} whether it added a product, what add-ons refused of a row saved otherwise, and the product's id
     *
     * @throws \OrillaCart\Shared\Domain\RuleViolation|\InvalidArgumentException why the row is refused
     */
    public function import(array $row, ?int $userId = null, ?array $columns = null): array
    {
        $read = $this->read($row);

        return $this->transactions->run(fn(): array => $this->apply($read, $userId, $columns));
    }

    /**
     * Reads every cell of the row and refuses what the shop would not take, writing nothing: what a caller that
     * writes more with the row (AddOnProductWriting) checks before its own first write.
     *
     * @param array<string, string> $row the row's cells by column id, as the file has them
     *
     * @throws \OrillaCart\Shared\Domain\RuleViolation|\InvalidArgumentException why the row is refused
     */
    public function read(array $row): ReadRow
    {
        $row = array_map(CsvFile::read(...), $row);
        $zone = $this->calendar->timezone();
        [$productId, $variationId] = $this->target($row);
        $status = self::status($row);
        self::identifiers($row);
        if ($productId === null) {
            $name = $row['name'] ?? '';
            if ($name === '' || ($row['price'] ?? '') === '') {
                throw new \InvalidArgumentException('A new product needs a name and a price.');
            }
            $changes = $this->productChanges($row, null, $zone);
            // Checked now; the levels a new product starts with are read once it is saved.
            $levels = $this->levels(null, $row);
        } else {
            $product = $this->products->product($productId);
            if ($variationId === null) {
                $changes = $this->productChanges($row, $product->sale, $zone);
                $levels = $this->levels(StockItemRef::product($productId), $row);
            } else {
                $variation = self::variationChanges($row, self::variation($product, $variationId), $zone);
                $levels = $this->levels(StockItemRef::variation($variationId), $row);
            }
        }

        return new ReadRow($row, $productId, $variationId, $status, $changes ?? [], $variation ?? [], $levels, self::lists($row));
    }

    /**
     * Writes a row read(): run in a transaction, so a refusal of one of its writes (a level changed meanwhile, a
     * post WordPress would not save) takes back the others. The product is read again first: what was saved with
     * it since the row was read (an add-on's attributes) stays.
     *
     * @param array<string, Column<ProductRow>|ProductColumn>|null $columns
     *
     * @return array{bool, ?string, int} whether it added a product, what add-ons refused of a row saved otherwise, and the product's id
     */
    public function apply(ReadRow $read, ?int $userId = null, ?array $columns = null): array
    {
        $columns ??= $this->columns->all();
        $row = $read->cells;
        $productId = $read->productId;
        $variationId = $read->variationId;
        if ($productId === null) {
            // A draft until its details are saved: a refused row leaves no product without them in the shop.
            $productId = $this->posts->create($row['name'] ?? '', 'draft');
            try {
                $saved = $this->products->save($productId, SaveProduct::unchanged($this->products->product($productId), $read->changes));
                $this->posts->change($productId, new ProductPostChange(null, $read->status ?? 'publish', $row['description'] ?? null, $row['short_description'] ?? null, ...[...$read->lists, ...self::identifiers($row)]));
                // Read again: saved as counted, the product starts at 0 in the active stockroom (StartCountingStock).
                $this->changeLevels(StockItemRef::product($productId), $this->levels(StockItemRef::product($productId), $row), $userId);
            } catch (\Throwable $e) {
                $this->posts->delete($productId);

                throw $e;
            }

            return [true, $this->addOns($row, $saved, null, $columns), $productId];
        }
        $product = $this->products->product($productId);
        if ($variationId === null) {
            $this->products->save($productId, SaveProduct::unchanged($product, $read->changes));
            $post = $this->postChange($productId, $product, $row, $read->status, $read->lists);
            if (!$post->isEmpty()) {
                $this->posts->change($productId, $post);
            }
            $this->changeLevels(StockItemRef::product($productId), $read->levels, $userId);
        } else {
            $this->products->changeVariation($productId, $variationId, SaveVariation::unchanged(self::variation($product, $variationId), $read->variation));
            $this->changeLevels(StockItemRef::variation($variationId), $read->levels, $userId);
        }

        return [false, $this->addOns($row, $this->products->product($productId), $variationId, $columns), $productId];
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{?int, ?int} the product's id, and the variation's for a variation; nulls for a new product
     */
    private function target(array $row): array
    {
        $variation = self::id($row, 'variation_id');
        $product = self::id($row, 'id');
        if ($variation !== null) {
            $owner = $this->lookup->idsOfStockItem(StockItemRef::variation($variation))[0] ?? throw new ExchangeRuleViolation('There is no variation %d.', 'orillacart_unknown_variation', values: [$variation]);
            if ($product !== null && $product !== $owner) {
                throw new ExchangeRuleViolation('Variation %1$d is not one of product %2$d.', 'orillacart_unknown_variation', values: [$variation, $product]);
            }

            return [$owner, $variation];
        }
        if ($product !== null) {
            return [$product, null];
        }
        $sku = $row['sku'] ?? '';

        return $sku === '' ? [null, null] : ($this->lookup->withSku($sku) ?? [null, null]);
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{price?: string, type?: string, sale?: ?SaveSale, sku?: ?string, taxable?: bool, stockMode?: string, purchasable?: bool, featured?: bool, weight?: ?string, length?: ?string, width?: ?string, height?: ?string, backorders?: string, backorderLimit?: ?int, lowStockThreshold?: ?int, taxCode?: ?string, taxGroupId?: ?int, shippingClassId?: ?int, priceVisibility?: string, downloadLimit?: ?int, downloadExpiryDays?: ?int, makerId?: ?int, responsibleId?: ?int, safetyExemption?: ?string, customsCode?: ?string, originCountry?: ?string, customsDescription?: ?string, noBarcode?: bool}
     */
    private function productChanges(array $row, ?SaleView $sale, \DateTimeZone $zone): array
    {
        $changes = self::common($row, $sale, $zone);
        if (($row['type'] ?? '') !== '') {
            $changes['type'] = self::choice($row['type'], SaveProduct::types(), 'type');
        }
        foreach (['taxable' => 'taxable', 'purchasable' => 'purchasable', 'featured' => 'featured'] as $column => $field) {
            if (($row[$column] ?? '') !== '') {
                $changes[$field] = self::yes($row[$column], $column);
            }
        }
        if (($row['backorders'] ?? '') !== '') {
            $changes['backorders'] = self::choice($row['backorders'], Backorders::values(), 'backorders');
        }
        if (($row['price_visibility'] ?? '') !== '') {
            $changes['priceVisibility'] = self::choice($row['price_visibility'], PriceVisibility::values(), 'price_visibility');
        }
        // An empty cell means the shop's default group, no class, and no limit.
        if (\array_key_exists('tax_group', $row)) {
            $changes['taxGroupId'] = $this->groups->taxGroup($row['tax_group']);
        }
        if (\array_key_exists('shipping_class', $row)) {
            $changes['shippingClassId'] = $this->groups->shippingClass($row['shipping_class']);
        }
        if (\array_key_exists('download_limit', $row)) {
            $changes['downloadLimit'] = self::number($row['download_limit'], 'download_limit', 1);
        }
        if (\array_key_exists('download_expiry_days', $row)) {
            $changes['downloadExpiryDays'] = self::number($row['download_expiry_days'], 'download_expiry_days', 1);
        }
        foreach (['maker' => 'makerId', 'responsible' => 'responsibleId'] as $column => $field) {
            if (\array_key_exists($column, $row)) {
                $changes[$field] = $this->groups->maker($row[$column], $column);
            }
        }
        if (\array_key_exists('safety_exemption', $row)) {
            $changes['safetyExemption'] = $row['safety_exemption'] === '' ? null : self::choice($row['safety_exemption'], SafetyExemption::values(), 'safety_exemption');
        }
        // An empty cell takes the value off.
        if (\array_key_exists('customs_code', $row)) {
            $changes['customsCode'] = $row['customs_code'] === '' ? null : self::matching($row['customs_code'], ProductDetails::CUSTOMS_CODE, 'customs_code', ProductDetails::CUSTOMS_CODE_MESSAGE);
        }
        if (\array_key_exists('origin_country', $row)) {
            $changes['originCountry'] = $row['origin_country'] === '' ? null : self::matching(strtoupper($row['origin_country']), ProductDetails::COUNTRY, 'origin_country', ProductDetails::COUNTRY_MESSAGE);
        }
        if (\array_key_exists('customs_description', $row)) {
            $changes['customsDescription'] = $row['customs_description'] === '' ? null : $row['customs_description'];
        }
        if (($row['no_barcode'] ?? '') !== '') {
            $changes['noBarcode'] = self::yes($row['no_barcode'], 'no_barcode');
        }
        // An empty cell takes the code off: the product goes by its tax group's again.
        if (\array_key_exists('tax_code', $row)) {
            try {
                $changes['taxCode'] = TaxCode::valid($row['tax_code']);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException('tax_code: ' . $e->getMessage(), 0, $e);
            }
        }

        return $changes;
    }

    /**
     * @param array<string, string> $row
     *
     * @return array{price?: string, sale?: ?SaveSale, sku?: ?string, stockMode?: string, weight?: ?string, length?: ?string, width?: ?string, height?: ?string, backorders?: ?string, backorderLimit?: ?int, lowStockThreshold?: ?int, barcode?: ?string, partNumber?: ?string}
     */
    private static function variationChanges(array $row, VariationView $variation, \DateTimeZone $zone): array
    {
        $changes = self::common($row, $variation->sale, $zone);
        if (\array_key_exists('backorders', $row)) {
            // Empty: as its product.
            $changes['backorders'] = $row['backorders'] === '' ? null : self::choice($row['backorders'], Backorders::values(), 'backorders');
        }
        // Checked with the product's (identifiers()).
        foreach (['gtin' => 'barcode', 'mpn' => 'partNumber'] as $column => $field) {
            if (\array_key_exists($column, $row)) {
                $changes[$field] = $row[$column] === '' ? null : $row[$column];
            }
        }

        return $changes;
    }

    /**
     * What products and variations both have.
     *
     * @param array<string, string> $row
     *
     * @return array{price?: string, sale?: ?SaveSale, sku?: ?string, stockMode?: string, weight?: ?string, length?: ?string, width?: ?string, height?: ?string, backorderLimit?: ?int, lowStockThreshold?: ?int}
     */
    private static function common(array $row, ?SaleView $sale, \DateTimeZone $zone): array
    {
        $changes = [];
        if (($row['price'] ?? '') !== '') {
            $changes['price'] = self::amount($row['price'], 'price');
        }
        if (\array_key_exists('sku', $row)) {
            $changes['sku'] = $row['sku'] === '' ? null : $row['sku'];
        }
        if (\array_key_exists('sale_price', $row) || \array_key_exists('sale_from', $row) || \array_key_exists('sale_until', $row)) {
            $price = \array_key_exists('sale_price', $row) ? $row['sale_price'] : ($sale->price ?? '');
            $from = \array_key_exists('sale_from', $row) ? self::moment($row['sale_from'], 'sale_from', $zone) : $sale?->from;
            $until = \array_key_exists('sale_until', $row) ? self::moment($row['sale_until'], 'sale_until', $zone) : $sale?->until;
            $changes['sale'] = $price === '' ? null : new SaveSale(self::amount($price, 'sale_price'), $from, $until);
        }
        if (($row['stock_mode'] ?? '') !== '') {
            $changes['stockMode'] = self::choice($row['stock_mode'], SaveProduct::stockModes(), 'stock_mode');
        }
        foreach (['weight' => 'weight', 'length' => 'length', 'width' => 'width', 'height' => 'height'] as $column => $field) {
            if (\array_key_exists($column, $row)) {
                $changes[$field] = $row[$column] === '' ? null : self::measure($row[$column], $column);
            }
        }
        if (\array_key_exists('backorder_limit', $row)) {
            $changes['backorderLimit'] = self::number($row['backorder_limit'], 'backorder_limit', 1);
        }
        if (\array_key_exists('low_stock_threshold', $row)) {
            $changes['lowStockThreshold'] = self::number($row['low_stock_threshold'], 'low_stock_threshold', 0);
        }

        return $changes;
    }

    private static function matching(string $value, string $pattern, string $column, string $message): string
    {
        return preg_match($pattern, $value) === 1 ? $value : throw new \InvalidArgumentException("{$column}: {$message}");
    }

    /**
     * The categories, brands and tags the row lists, each null when the file has no such column.
     *
     * @param array<string, string> $row
     *
     * @return array{categories: ?list<string>, brands: ?list<string>, tags: ?list<string>}
     */
    private static function lists(array $row): array
    {
        $list = static fn(string $column): ?array => \array_key_exists($column, $row) ? TermNames::listed($row[$column]) : null;

        return [
            'categories' => \array_key_exists('categories', $row) ? TermNames::listedPaths($row['categories']) : null,
            'brands' => $list('brands'),
            'tags' => $list('tags'),
        ];
    }

    /**
     * The barcode, the part number and the safety texts, each null when the file has no such column.
     *
     * @param array<string, string> $row
     *
     * @return array{barcode: ?string, partNumber: ?string, warnings: ?string, safetyFiles: ?list<string>}
     */
    private static function identifiers(array $row): array
    {
        $barcode = $row['gtin'] ?? null;
        if (($barcode ?? '') !== '' && !Barcode::isOne((string) $barcode)) {
            throw new \InvalidArgumentException('gtin: ' . \sprintf(Barcode::MESSAGE, $barcode));
        }
        $partNumber = $row['mpn'] ?? null;
        if ($partNumber !== null && mb_strlen($partNumber) > ProductDetails::PART_NUMBER_MOST) {
            throw new \InvalidArgumentException(\sprintf('mpn: it has at most %d characters.', ProductDetails::PART_NUMBER_MOST));
        }

        $warnings = $row['safety_warnings'] ?? null;
        if ($warnings !== null && mb_strlen($warnings) > SafetyWords::MOST) {
            throw new \InvalidArgumentException(\sprintf('safety_warnings: they have at most %d characters.', SafetyWords::MOST));
        }

        return ['barcode' => $barcode, 'partNumber' => $partNumber, 'warnings' => $warnings, 'safetyFiles' => \array_key_exists('safety_files', $row) ? TermNames::listed($row['safety_files']) : null];
    }

    /**
     * What the row changes of an existing product's post: only what differs from it, so texts it leaves as they
     * are go through no filter again.
     *
     * @param array<string, string>                                                $row
     * @param array{categories: ?list<string>, brands: ?list<string>, tags: ?list<string>} $lists
     */
    private function postChange(int $productId, ProductView $product, array $row, ?string $status, array $lists): ProductPostChange
    {
        $post = $this->posts->of([$productId])[$productId] ?? null;
        $name = ($row['name'] ?? '') === '' || $row['name'] === $product->name ? null : $row['name'];
        if ($post === null) {
            return new ProductPostChange($name, $status, $row['description'] ?? null, $row['short_description'] ?? null, ...[...$lists, ...self::identifiers($row)]);
        }
        $identifiers = self::identifiers($row);
        $text = static fn(?string $value, string $was): ?string => $value === null || $value === trim($was) ? null : $value;

        return new ProductPostChange(
            $name,
            $status === $post->status ? null : $status,
            $text($row['description'] ?? null, $post->description),
            $text($row['short_description'] ?? null, $post->shortDescription),
            self::differing($lists['categories'], $post->categories),
            self::differing($lists['brands'], $post->brands),
            self::differing($lists['tags'], $post->tags),
            $text($identifiers['barcode'], $post->barcode),
            $text($identifiers['partNumber'], $post->partNumber),
            $text($identifiers['warnings'], $post->warnings),
            self::differing($identifiers['safetyFiles'], $post->safetyFiles),
        );
    }

    /**
     * The terms wanted, or null when they are the ones the post has, in whatever order.
     *
     * @param list<string>|null $wanted
     * @param list<string>      $was
     *
     * @return list<string>|null
     */
    private static function differing(?array $wanted, array $was): ?array
    {
        if ($wanted === null) {
            return null;
        }
        $sorted = $wanted;
        sort($sorted);
        sort($was);

        return $sorted === $was ? null : $wanted;
    }

    /**
     * The levels the row changes, read before anything is written: only the stockrooms it has a column of, and
     * of them those whose level the cell changes. An empty cell removes the stockroom's level. A level below zero
     * is what the item owes on backorders: as it is, it stays; changed, it is refused.
     *
     * @param StockItemRef|null    $item    null for a new product, which has no levels yet
     * @param array<string, string> $row
     *
     * @return array<int, array{?int, ?int}> by stockroom: the level wanted (null: none), and the one read
     */
    private function levels(?StockItemRef $item, array $row): array
    {
        $now = $item === null ? [] : ($this->stock->levelsOf([$item])["{$item->kind}:{$item->id}"] ?? []);
        $changes = [];
        foreach ($row as $column => $value) {
            // A stockroom's column is stock_<id>; stock_mode and the like are columns of their own.
            if (preg_match('/^' . ProductColumns::STOCK . '(\d+)$/D', $column, $match) !== 1) {
                continue;
            }
            $room = (int) $match[1];
            $wanted = self::number($value, $column, \PHP_INT_MIN);
            $was = $now[$room] ?? null;
            if ($wanted === $was) {
                continue;
            }
            if ($wanted !== null && $wanted < 0) {
                throw new \InvalidArgumentException(\sprintf('%1$s: "%2$s" is below zero; a level below zero is the backorders the item owes, which an import leaves as they are (%3$s now).', $column, $value, $was === null ? 'none' : (string) $was));
            }
            $changes[$room] = [$wanted, $was];
        }

        return $changes;
    }

    /** @param array<int, array{?int, ?int}> $levels by stockroom: the level wanted, and the one read */
    private function changeLevels(StockItemRef $item, array $levels, ?int $userId): void
    {
        if ($levels === []) {
            return;
        }
        $this->stock->changeLevels(
            array_map(static fn(int $room, array $level): ChangeStockLevel => new ChangeStockLevel($item->kind, $item->id, $room, quantity: $level[0], was: $level[1]), array_keys($levels), array_values($levels)),
            new StockNote(StockReason::Import, null, $userId),
        );
    }

    /**
     * @param array<string, string>                                $row
     * @param array<string, Column<ProductRow>|ProductColumn> $columns
     *
     * @return string|null what add-ons refused; the row is saved all the same
     */
    private function addOns(array $row, ProductView $product, ?int $variationId, array $columns): ?string
    {
        $item = ProductsExport::item(new ProductRow($product, $variationId === null ? null : self::variation($product, $variationId), new ProductPost('', '', '', [], [], []), []));
        $refused = [];
        foreach ($columns as $id => $column) {
            if (!$column instanceof ImportsProductColumn || !\array_key_exists($id, $row)) {
                continue;
            }
            try {
                $column->import($item, $row[$id]);
            } catch (\InvalidArgumentException $e) {
                $refused[] = "{$column->label()}: {$e->getMessage()}";
            }
        }

        return $refused === [] ? null : 'Saved, but ' . implode('; ', $refused);
    }

    private static function variation(ProductView $product, int $variationId): VariationView
    {
        foreach ($product->variations as $variation) {
            if ($variation->id === $variationId) {
                return $variation;
            }
        }

        throw new ExchangeRuleViolation('There is no variation %d.', 'orillacart_unknown_variation', values: [$variationId]);
    }

    /** @param array<string, string> $row */
    private static function status(array $row): ?string
    {
        return ($row['status'] ?? '') === '' ? null : self::choice($row['status'], self::STATUSES, 'status');
    }

    /** @param array<string, string> $row */
    private static function id(array $row, string $column): ?int
    {
        $value = $row[$column] ?? '';
        if ($value === '') {
            return null;
        }
        if (!ctype_digit($value) || (int) $value < 1) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s" is not an id.', $column, $value));
        }

        return (int) $value;
    }

    private static function amount(string $value, string $column): string
    {
        $read = self::decimal($value, $column);
        if ($read === null || preg_match(SaveProduct::AMOUNT, $read) !== 1) {
            throw new ExchangeRuleViolation('%1$s: "%2$s" is not an amount such as 19.90.', 'orillacart_invalid_cell', values: [$column, $value]);
        }

        return $read;
    }

    private static function measure(string $value, string $column): string
    {
        $read = self::decimal($value, $column);
        if ($read === null || preg_match(SaveProduct::MEASURE, $read) !== 1) {
            throw new ExchangeRuleViolation('%1$s: "%2$s" is not a number of zero or more.', 'orillacart_invalid_cell', values: [$column, $value]);
        }

        return $read;
    }

    /** The cell's number with a decimal point (AmountText), or null; one written ambiguously is refused. */
    private static function decimal(string $value, string $column): ?string
    {
        if (AmountText::ambiguous($value)) {
            throw new ExchangeRuleViolation('%1$s: "%2$s" could be a whole number with a thousands separator or a number with a decimal comma. Write it without the separator, such as 1299, or with a decimal point, such as 1.299.', 'orillacart_ambiguous_amount', values: [$column, $value]);
        }

        return AmountText::read($value);
    }

    private static function number(string $value, string $column, int $least): ?int
    {
        if ($value === '') {
            return null;
        }
        if (preg_match('/^-?\d{1,9}$/D', $value) !== 1 || (int) $value < $least) {
            throw new \InvalidArgumentException($least === \PHP_INT_MIN ? \sprintf('%s: "%s" is not a whole number.', $column, $value) : \sprintf('%s: "%s" is not a whole number of %d or more.', $column, $value, $least));
        }

        return (int) $value;
    }

    private static function yes(string $value, string $column): bool
    {
        return match (strtolower($value)) {
            'yes', 'y', '1', 'true' => true,
            'no', 'n', '0', 'false' => false,
            default => throw new \InvalidArgumentException(\sprintf('%s: "%s" is not yes or no.', $column, $value)),
        };
    }

    /** A date and time; without an offset, in the shop's time zone. */
    private static function moment(string $value, string $column, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if ($value === '') {
            return null;
        }
        try {
            return ShopTime::moment($value, $zone);
        } catch (\Exception) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s" is not a date.', $column, $value));
        }
    }

    /**
     * @param list<string> $choices
     */
    private static function choice(string $value, array $choices, string $column): string
    {
        $value = strtolower($value);
        if (!\in_array($value, $choices, true)) {
            throw new \InvalidArgumentException(\sprintf('%s: "%s" is not one of %s.', $column, $value, implode(', ', $choices)));
        }

        return $value;
    }
}
