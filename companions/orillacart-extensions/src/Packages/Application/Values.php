<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\Cart\ShownCart;
use OrillaCart\Extension\Cart\ShownCartLine;
use OrillaCart\Extension\Catalog\AttributeDraft;
use OrillaCart\Extension\Catalog\AttributeSetSummary;
use OrillaCart\Extension\Catalog\AttributeSummary;
use OrillaCart\Extension\Catalog\BrandSummary;
use OrillaCart\Extension\Catalog\CatalogFacet;
use OrillaCart\Extension\Catalog\CatalogPage;
use OrillaCart\Extension\Catalog\CatalogProduct;
use OrillaCart\Extension\Catalog\CatalogQuery;
use OrillaCart\Extension\Catalog\CategorySummary;
use OrillaCart\Extension\Catalog\MakerSummary;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Extension\Catalog\ProductSummary;
use OrillaCart\Extension\Catalog\ProductVariationSummary;
use OrillaCart\Extension\Catalog\VariationDraft;
use OrillaCart\Extension\Checkout\FeeQuery;
use OrillaCart\Extension\Customer\CustomerSummary;
use OrillaCart\Extension\Customer\NewCustomer;
use OrillaCart\Extension\Marketing\Discount;
use OrillaCart\Extension\Marketing\NewCoupon;
use OrillaCart\Extension\Marketing\Subscription;
use OrillaCart\Extension\Order\NewOrderItem;
use OrillaCart\Extension\Order\NewOrderRequest;
use OrillaCart\Extension\Order\OrderAddress;
use OrillaCart\Extension\Order\OrderLine;
use OrillaCart\Extension\Order\OrderQuote;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCart\Extension\Order\ShippingChoice;
use OrillaCart\Extension\Payment\Notification;
use OrillaCart\Extension\Payment\PaymentReturn;
use OrillaCart\Extension\Payment\PaymentSession;
use OrillaCart\Extension\Payment\RefundRequest;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\PriceQuery;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\CustomsDeclaration;
use OrillaCart\Extension\Shipping\CustomsGoods;
use OrillaCart\Extension\Shipping\PickupQuery;
use OrillaCart\Extension\Shipping\Shipment;
use OrillaCart\Extension\Shipping\ShipmentItem;
use OrillaCart\Extension\Shipping\ShipmentRequest;
use OrillaCartExtensions\Scripting\Application\RequestHeaders;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * The add-on API's records as a script sees them: maps with snake_case keys, amounts as money. Read-only by
 * nature, as the script gets a copy.
 */
final class Values
{
    /** @return array<string, mixed> */
    public static function session(PaymentSession $session): array
    {
        return [
            'payment_id' => $session->paymentId,
            'order_number' => $session->orderNumber,
            'amount' => Money::of($session->amount),
            'currency' => $session->currency,
            'return_url' => $session->returnUrl,
            'cancel_url' => $session->cancelUrl,
            'notification_url' => $session->notificationUrl,
            'items' => array_map(static fn($item): array => ['name' => $item->name, 'sku' => $item->sku, 'quantity' => $item->quantity, 'unit_amount' => Money::of($item->unitAmount)], $session->items),
            'breakdown' => $session->breakdown === null ? null : [
                'item_total' => Money::of($session->breakdown->itemTotal),
                'tax' => Money::of($session->breakdown->tax),
                'shipping' => Money::of($session->breakdown->shipping),
                'discount' => Money::of($session->breakdown->discount),
                'handling' => Money::of($session->breakdown->handling),
            ],
            'included_tax' => $session->includedTax,
            'ship_to' => $session->shipTo === null ? null : [
                'name' => $session->shipTo->name,
                'street' => $session->shipTo->street,
                'city' => $session->shipTo->city,
                'postcode' => $session->shipTo->postcode,
                'country' => $session->shipTo->country,
                'state' => $session->shipTo->state,
            ],
            'email' => $session->email,
        ];
    }

    /**
     * @param list<string> $named the headers the gateway names (RequestHeaders)
     *
     * @return array<string, mixed>
     */
    public static function notification(Notification $notification, array $named): array
    {
        $headers = [];
        foreach ($notification->headers as $name => $value) {
            $headers[strtolower((string) $name)] = \is_array($value) ? implode(', ', array_map(strval(...), $value)) : (string) $value;
        }
        $json = json_decode($notification->body, true);

        return ['headers' => RequestHeaders::read($headers, $named), 'body' => $notification->body, 'raw' => $notification->body, 'json' => \is_array($json) ? $json : null, 'form' => self::form($notification), 'query' => $notification->query];
    }

    /** The most fields read of a form a provider sends. */
    private const int MOST_FORM_FIELDS = 1000;

    /**
     * The fields of a notification sent as a form, in the order sent and named as sent: a signature is made over
     * them so, and PHP's own reading renames some and keeps one of two alike. Null when it is no form, a field comes
     * twice (which of the two was signed is not known), or there are too many.
     *
     * @return array<array-key, string>|null
     */
    private static function form(Notification $notification): ?array
    {
        $type = strtolower(trim(explode(';', $notification->header('content-type'))[0]));
        if ($type !== 'application/x-www-form-urlencoded' || $notification->body === '') {
            return null;
        }
        $pairs = explode('&', $notification->body, self::MOST_FORM_FIELDS + 2);
        if (\count($pairs) > self::MOST_FORM_FIELDS) {
            return null;
        }
        $fields = [];
        foreach ($pairs as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = explode('=', $pair, 2) + [1 => ''];
            $name = urldecode($name);
            $value = urldecode($value);
            if (\array_key_exists($name, $fields) || !mb_check_encoding($name, 'UTF-8') || !mb_check_encoding($value, 'UTF-8')) {
                return null;
            }
            $fields[$name] = $value;
        }

        return $fields;
    }

    /** @return array<string, mixed> */
    public static function paymentReturn(PaymentReturn $return): array
    {
        return ['query' => $return->query, 'cancelled' => $return->cancelled];
    }

    /** @return array<string, mixed> */
    public static function refund(RefundRequest $request): array
    {
        return [
            'id' => $request->id,
            'order_number' => $request->orderNumber,
            'reference' => $request->reference,
            'transaction_id' => $request->transactionId,
            'amount' => Money::of($request->amount),
            'currency' => $request->currency,
            'reason' => $request->reason,
        ];
    }

    /** @return array<string, string|bool> */
    public static function settings(Settings $settings): array
    {
        return $settings->all();
    }

    /** @return array<string, mixed> */
    public static function shipment(Shipment $shipment): array
    {
        return [
            'country' => $shipment->country,
            'state' => $shipment->state,
            'postcode' => $shipment->postcode,
            'items' => array_map(static fn(ShipmentItem $item): array => ['quantity' => $item->quantity, 'weight' => $item->weight, 'length' => $item->length, 'width' => $item->width, 'height' => $item->height, 'name' => $item->name], $shipment->items),
            'subtotal' => Money::of($shipment->subtotal),
            'currency' => $shipment->currency,
            'weight_unit' => $shipment->weightUnit,
            'dimension_unit' => $shipment->dimensionUnit,
            'weight' => $shipment->weight(),
        ];
    }

    /** @return array<string, mixed> */
    public static function pickupQuery(PickupQuery $query): array
    {
        return ['service' => $query->service, 'country' => $query->country, 'postcode' => $query->postcode, 'city' => $query->city];
    }

    /** @return array<string, mixed> */
    public static function shipmentRequest(ShipmentRequest $request): array
    {
        return [
            'reference' => $request->reference,
            'service' => $request->service,
            'recipient_name' => $request->recipientName,
            'phone' => $request->phone,
            'email' => $request->email,
            'street' => $request->street,
            'city' => $request->city,
            'postcode' => $request->postcode,
            'country' => $request->country,
            'state' => $request->state,
            'pickup_point_id' => $request->pickupPointId,
            'contents' => self::shipment($request->contents),
            'cash_on_delivery' => $request->cashOnDelivery === null ? null : Money::of($request->cashOnDelivery),
            'declared_value' => Money::of($request->declaredValue),
            'parcels' => $request->parcels,
            'customs' => $request->customs === null ? null : self::customs($request->customs),
        ];
    }

    /** @return array<string, mixed> */
    private static function customs(CustomsDeclaration $customs): array
    {
        return [
            'import_scheme' => $customs->importScheme,
            'import_number' => $customs->importNumber,
            'currency' => $customs->currency,
            'weight_unit' => $customs->weightUnit,
            'goods' => array_map(static fn(CustomsGoods $one): array => [
                'product_id' => $one->productId,
                'variation_id' => $one->variationId,
                'name' => $one->name,
                'quantity' => $one->quantity,
                'description' => $one->description,
                'customs_code' => $one->customsCode,
                'origin_country' => $one->originCountry,
                'unit_value' => Ops::inCurrency(Money::of($one->unitValue), $customs->currency),
                'value' => Ops::inCurrency(Money::of($one->value), $customs->currency),
                'unit_weight' => $one->unitWeight,
                'seller_number' => $one->sellerNumber,
                'part_number' => $one->partNumber,
                'barcode' => $one->barcode,
                'no_barcode' => $one->noBarcode,
            ], $customs->goods),
        ];
    }

    /** @return array<string, mixed> */
    public static function order(OrderSummary $order): array
    {
        return [
            'number' => $order->number,
            'status' => $order->status,
            'placed_at' => $order->placedAt->format(\DATE_ATOM),
            'paid_at' => $order->paidAt?->format(\DATE_ATOM),
            'email' => $order->email,
            'customer_id' => $order->customerId,
            'source' => $order->source,
            'billing' => self::address($order->billing),
            'shipping_address' => $order->shippingAddress === null ? null : self::address($order->shippingAddress),
            'lines' => array_map(static fn(OrderLine $line): array => [
                'product_id' => $line->productId,
                'variation_id' => $line->variationId,
                'sku' => $line->sku,
                'name' => $line->name,
                'quantity' => $line->quantity,
                'unit_price' => Money::of($line->unitPrice),
                'total' => Money::of($line->total),
                'tax' => Money::of($line->tax),
                'personalisation' => $line->personalisation,
                'type' => $line->type,
                'add_on_type' => $line->addOnType,
                'adjustments' => array_map(static fn(array $adjustment): array => ['amount' => Money::of($adjustment['amount'])] + $adjustment, $line->adjustments),
            ], $order->lines),
            'subtotal' => Money::of($order->subtotal),
            'discount' => Money::of($order->discount),
            'shipping_total' => Money::of($order->shippingTotal),
            'tax' => Money::of($order->tax),
            'total' => Money::of($order->total),
            'refunded' => Money::of($order->refunded),
            'currency' => $order->currency,
            'shop_currency' => $order->shopCurrency,
            'exchange_rate' => $order->exchangeRate,
            'language' => $order->language,
            'payment' => $order->payment,
            'transaction_id' => $order->transactionId,
            'shipping' => $order->shipping,
            'shipping_option' => $order->shippingOption,
            'note' => $order->note,
            'fields' => $order->fields,
            // Amounts, as the order's others are: money in the order's currency.
            'fees' => array_map(static fn(string $amount): Money => Ops::inCurrency(Money::of($amount), $order->currency), $order->fees),
            'test' => $order->test,
            'erased' => $order->erased,
        ];
    }

    /** @return array<string, mixed> */
    public static function product(ProductSummary $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'type' => $product->type,
            'sku' => $product->sku,
            'price' => Money::of($product->price),
            'regular_price' => $product->regularPrice === null ? null : Money::of($product->regularPrice),
            'for_sale' => $product->forSale,
            'available' => $product->available,
            'on_backorder' => $product->onBackorder,
            'variations' => array_map(self::variation(...), $product->variations),
            'published' => $product->published,
            'attributes' => array_map(self::attribute(...), $product->attributes),
            'category_ids' => $product->categoryIds,
            'brand_ids' => $product->brandIds,
            'safety' => $product->safety === null ? null : [
                'maker_id' => $product->safety->makerId,
                'responsible_id' => $product->safety->responsibleId,
                'exemption' => $product->safety->exemption,
                'warnings' => $product->safety->warnings,
                'files' => $product->safety->files,
            ],
            'barcode' => $product->barcode,
            'part_number' => $product->partNumber,
            'customs' => $product->customs === null ? null : [
                'code' => $product->customs->code,
                'origin_country' => $product->customs->originCountry,
                'description' => $product->customs->description,
                'no_barcode' => $product->customs->noBarcode,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function variation(ProductVariationSummary $variation): array
    {
        return [
            'id' => $variation->id,
            'label' => $variation->label,
            'sku' => $variation->sku,
            'price' => Money::of($variation->price),
            'regular_price' => $variation->regularPrice === null ? null : Money::of($variation->regularPrice),
            'for_sale' => $variation->forSale,
            'available' => $variation->available,
            'barcode' => $variation->barcode,
            'part_number' => $variation->partNumber,
        ];
    }

    /** @return array<string, mixed> */
    public static function subscription(Subscription $subscription): array
    {
        return ['id' => $subscription->id, 'email' => $subscription->email, 'first_name' => $subscription->firstName, 'last_name' => $subscription->lastName, 'customer_id' => $subscription->customerId, 'subscribed' => $subscription->subscribed, 'signed_up_at' => $subscription->signedUpAt->format(\DATE_ATOM)];
    }

    /** @return array{id: int, name: string, required: bool, options: list<array{id: int, name: string}>} */
    public static function attribute(AttributeSummary $attribute): array
    {
        return ['id' => $attribute->id, 'name' => $attribute->name, 'required' => $attribute->required, 'options' => array_map(static fn(int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($attribute->options), array_values($attribute->options))];
    }

    /** @return array<string, mixed> */
    public static function attributeSet(AttributeSetSummary $set): array
    {
        return ['id' => $set->id, 'name' => $set->name, 'active' => $set->active, 'attributes' => array_map(self::attribute(...), $set->attributes)];
    }

    /** @return array<string, mixed> */
    public static function category(CategorySummary $category): array
    {
        return ['id' => $category->id, 'name' => $category->name, 'parent_id' => $category->parentId, 'path' => $category->path, 'products' => $category->products];
    }

    /** @return array<string, mixed> */
    public static function brand(BrandSummary $brand): array
    {
        return ['id' => $brand->id, 'name' => $brand->name, 'parent_id' => $brand->parentId, 'path' => $brand->path, 'products' => $brand->products];
    }

    /** @return array<string, mixed> */
    public static function maker(MakerSummary $maker): array
    {
        return ['id' => $maker->id, 'name' => $maker->name, 'address' => $maker->address, 'country' => $maker->country, 'contact' => $maker->contact, 'responsible_id' => $maker->responsibleId, 'in_eu' => $maker->inEu];
    }

    /** What a catalogue query map may give, for shop.catalog.list (design 74). */
    public const array CATALOG_KEYS = ['words', 'category_id', 'tag_id', 'brand_ids', 'filters', 'price_min', 'price_max', 'in_stock', 'featured', 'on_sale', 'sort', 'page', 'per_page', 'facets', 'cards'];

    /**
     * A script's catalogue query: ids as numbers or digits, amounts as decimal text or money.
     *
     * @param array<mixed> $map
     */
    public static function catalogQuery(array $map): CatalogQuery
    {
        $unknown = array_diff(array_map(strval(...), array_keys($map)), self::CATALOG_KEYS);
        if ($unknown !== []) {
            throw new \InvalidArgumentException(\sprintf('shop.catalog.list takes %s; not %s.', implode(', ', self::CATALOG_KEYS), implode(', ', $unknown)));
        }
        $id = static fn(mixed $value): ?int => \is_int($value) || (\is_string($value) && ctype_digit($value)) || (\is_float($value) && floor($value) === $value) ? (int) $value : null;
        $amount = static fn(mixed $value): ?string => $value === null ? null : self::text($value);
        $filters = [];
        foreach (\is_array($map['filters'] ?? null) ? $map['filters'] : [] as $key => $values) {
            $filters[(string) $key] = array_values(array_map(self::text(...), \is_array($values) ? $values : [$values]));
        }

        return new CatalogQuery(
            words: isset($map['words']) ? self::text($map['words']) : null,
            categoryId: $id($map['category_id'] ?? null),
            tagId: $id($map['tag_id'] ?? null),
            brandIds: array_values(array_filter(array_map($id, \is_array($map['brand_ids'] ?? null) ? $map['brand_ids'] : []), static fn(?int $brand): bool => $brand !== null)),
            filters: $filters,
            priceMin: $amount($map['price_min'] ?? null),
            priceMax: $amount($map['price_max'] ?? null),
            inStock: Ops::flag($map['in_stock'] ?? false, 'in_stock'),
            featured: Ops::flag($map['featured'] ?? false, 'featured'),
            onSale: Ops::flag($map['on_sale'] ?? false, 'on_sale'),
            sort: isset($map['sort']) ? self::text($map['sort']) : '',
            page: $id($map['page'] ?? null) ?? 1,
            perPage: $id($map['per_page'] ?? null) ?? 12,
            facets: Ops::flag($map['facets'] ?? false, 'facets'),
            cards: Ops::flag($map['cards'] ?? false, 'cards'),
        );
    }

    /** @return array<string, mixed> */
    public static function catalogPage(CatalogPage $page): array
    {
        return [
            'products' => array_map(static fn(CatalogProduct $p): array => ['id' => $p->id, 'name' => $p->name, 'type' => $p->type, 'url' => $p->url, 'image' => $p->image, 'price' => $p->price, 'regular_price' => $p->regularPrice, 'highest_price' => $p->highestPrice, 'with_tax' => $p->withTax, 'for_sale' => $p->forSale, 'in_stock' => $p->inStock, 'on_backorder' => $p->onBackorder, 'featured' => $p->featured], $page->products),
            'total' => $page->total,
            'page' => $page->page,
            'pages' => $page->pages,
            'per_page' => $page->perPage,
            'facets' => array_map(static fn(CatalogFacet $f): array => ['key' => $f->key, 'label' => $f->label, 'values' => $f->values], $page->facets),
            'price_range' => $page->priceRange === null ? null : ['low' => $page->priceRange[0], 'high' => $page->priceRange[1]],
            'cards' => $page->cards,
            'sorts' => $page->sorts,
        ];
    }

    /** What a product map may give, for shop.products.create and change (design 69). */
    public const array PRODUCT_KEYS = ['name', 'price', 'type', 'sku', 'sale_price', 'description', 'short_description', 'categories', 'tags', 'stock', 'stockrooms', 'stock_mode', 'weight', 'featured', 'attributes', 'attribute_set_ids', 'maker_id', 'responsible_id', 'safety_exemption', 'safety_warnings', 'barcode', 'part_number', 'no_barcode', 'customs_code', 'origin_country', 'customs_description'];

    /** What a variation map may give, for shop.products.add_variation and change_variation. */
    public const array VARIATION_KEYS = ['options', 'price', 'sku', 'sale_price', 'stock', 'barcode', 'part_number'];

    /**
     * @param array<mixed> $map
     *
     * @throws ScriptError for a key the map may not have, or a value of the wrong kind
     */
    public static function productDraft(array $map): ProductDraft
    {
        self::only($map, self::PRODUCT_KEYS, 'A product');
        $stockrooms = null;
        if (isset($map['stockrooms'])) {
            if (!\is_array($map['stockrooms'])) {
                throw new ScriptError('stockrooms is a map of stockroom id → level: { "2": 5 }.');
            }
            $stockrooms = [];
            foreach ($map['stockrooms'] as $room => $level) {
                $stockrooms[(int) $room] = self::whole($level, 'stockrooms');
            }
        }

        return new ProductDraft(
            name: self::optionalText($map['name'] ?? null),
            price: self::amount($map['price'] ?? null),
            type: self::optionalText($map['type'] ?? null),
            sku: self::optionalText($map['sku'] ?? null),
            salePrice: \array_key_exists('sale_price', $map) ? (self::amount($map['sale_price']) ?? '') : null,
            description: self::optionalText($map['description'] ?? null),
            shortDescription: self::optionalText($map['short_description'] ?? null),
            categories: self::texts($map, 'categories'),
            tags: self::texts($map, 'tags'),
            stock: isset($map['stock']) ? self::whole($map['stock'], 'stock') : null,
            stockrooms: $stockrooms,
            stockMode: self::optionalText($map['stock_mode'] ?? null),
            weight: self::optionalText($map['weight'] ?? null),
            featured: isset($map['featured']) ? Ops::flag($map['featured'], 'featured') : null,
            attributes: isset($map['attributes']) ? self::attributeDrafts($map['attributes']) : null,
            attributeSetIds: isset($map['attribute_set_ids']) ? array_map(static fn(mixed $id): int => self::whole($id, 'attribute_set_ids'), \is_array($map['attribute_set_ids']) ? array_values($map['attribute_set_ids']) : throw new ScriptError('attribute_set_ids is a list of ids.')) : null,
            makerId: isset($map['maker_id']) ? self::whole($map['maker_id'], 'maker_id') : null,
            responsibleId: isset($map['responsible_id']) ? self::whole($map['responsible_id'], 'responsible_id') : null,
            safetyExemption: self::optionalText($map['safety_exemption'] ?? null),
            safetyWarnings: self::optionalText($map['safety_warnings'] ?? null),
            barcode: self::optionalText($map['barcode'] ?? null),
            partNumber: self::optionalText($map['part_number'] ?? null),
            noBarcode: isset($map['no_barcode']) ? Ops::flag($map['no_barcode'], 'no_barcode') : null,
            customsCode: self::optionalText($map['customs_code'] ?? null),
            originCountry: self::optionalText($map['origin_country'] ?? null),
            customsDescription: self::optionalText($map['customs_description'] ?? null),
        );
    }

    /**
     * @param array<mixed> $map
     *
     * @throws ScriptError
     */
    public static function variationDraft(array $map): VariationDraft
    {
        self::only($map, self::VARIATION_KEYS, 'A variation');
        $options = [];
        if (isset($map['options'])) {
            if (!\is_array($map['options'])) {
                throw new ScriptError('options is a map of attribute → option: { Colour: "Red" }.');
            }
            foreach ($map['options'] as $attribute => $option) {
                $options[(string) $attribute] = self::text($option);
            }
        }

        return new VariationDraft(
            $options,
            self::amount($map['price'] ?? null),
            self::optionalText($map['sku'] ?? null),
            \array_key_exists('sale_price', $map) ? (self::amount($map['sale_price']) ?? '') : null,
            isset($map['stock']) ? self::whole($map['stock'], 'stock') : null,
            self::optionalText($map['barcode'] ?? null),
            self::optionalText($map['part_number'] ?? null),
        );
    }

    /**
     * `[{ name, options: [..], required }]` as attribute drafts.
     *
     * @return list<AttributeDraft>
     *
     * @throws ScriptError
     */
    public static function attributeDrafts(mixed $list): array
    {
        if (!\is_array($list) || !array_is_list($list)) {
            throw new ScriptError('attributes is a list: [{ name: "Colour", options: ["Red", "Blue"], required: true }].');
        }

        return array_map(static function (mixed $attribute): AttributeDraft {
            if (!\is_array($attribute) || !\is_array($attribute['options'] ?? null)) {
                throw new ScriptError('An attribute is { name, options: [..], required }.');
            }
            self::only($attribute, ['name', 'options', 'required'], 'An attribute');

            return new AttributeDraft(self::text($attribute['name'] ?? ''), array_values(array_map(self::text(...), $attribute['options'])), Ops::flag($attribute['required'] ?? false, 'required'));
        }, $list);
    }

    /**
     * @param array<mixed> $map
     * @param list<string> $keys
     */
    public static function only(array $map, array $keys, string $what): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($map)), $keys);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('%s has no "%s": it takes %s.', $what, implode('", "', $unknown), implode(', ', $keys)));
        }
    }

    /**
     * @param array<mixed> $map
     *
     * @return list<string>|null
     */
    private static function texts(array $map, string $key): ?array
    {
        if (!isset($map[$key])) {
            return null;
        }
        if (!\is_array($map[$key])) {
            throw new ScriptError(\sprintf('%s is a list of names.', $key));
        }

        return array_values(array_map(self::text(...), $map[$key]));
    }

    private static function whole(mixed $value, string $key): int
    {
        if (\is_int($value) || (\is_float($value) && floor($value) === $value) || (\is_string($value) && preg_match('/^-?\d+$/D', $value) === 1)) {
            return (int) $value;
        }

        throw new ScriptError(\sprintf('%s is a whole number.', $key));
    }

    /** @return array<string, mixed> */
    public static function customer(CustomerSummary $customer): array
    {
        return [
            'id' => $customer->id,
            'email' => $customer->email,
            'first_name' => $customer->firstName,
            'last_name' => $customer->lastName,
            'registered_at' => $customer->registeredAt->format(\DATE_ATOM),
            'billing' => $customer->billing === null ? null : self::address($customer->billing),
            'shipping_address' => $customer->shippingAddress === null ? null : self::address($customer->shippingAddress),
            'group_ids' => $customer->groupIds,
            'orders' => $customer->orders,
            'addresses_from_order' => $customer->addressesFromOrder,
            'test' => $customer->test,
        ];
    }

    /** What a customer map may give, for shop.customers.create. */
    public const array CUSTOMER_KEYS = ['email', 'first_name', 'last_name', 'billing', 'shipping_address', 'test'];

    /**
     * `shop.customers.create({ email, first_name, last_name, billing, shipping_address, test })` as a new customer;
     * the addresses are optional, each { first_name, last_name, street, city, postcode, country, state, phone }.
     *
     * @param array<mixed> $map
     *
     * @throws ScriptError for a key the map may not have, or an address that is not a map
     */
    public static function newCustomer(array $map): NewCustomer
    {
        self::only($map, self::CUSTOMER_KEYS, 'A customer');
        $address = static function (string $key) use ($map): ?OrderAddress {
            $value = $map[$key] ?? null;
            if ($value === null) {
                return null;
            }

            return \is_array($value) ? self::orderAddress($value) : throw new ScriptError(\sprintf('%s is an address: { first_name, last_name, street, city, postcode, country, state, phone }.', $key));
        };

        return new NewCustomer(self::text($map['email'] ?? ''), self::text($map['first_name'] ?? ''), self::text($map['last_name'] ?? ''), $address('billing'), $address('shipping_address'), Ops::flag($map['test'] ?? false, 'test'));
    }

    /** How many customers a script may put in a group at once: each new one's account is read. */
    public const int MOST_IN_GROUP = 10_000;

    /**
     * Who is in a group from now on, for shop.customers.fill_group.
     *
     * @return list<int>
     *
     * @throws ScriptError for what is no list of ids, or too many
     */
    public static function customerIds(mixed $list): array
    {
        if (\is_array($list) && \count($list) > self::MOST_IN_GROUP) {
            throw new ScriptError(\sprintf('A script fills a group with at most %d customers.', self::MOST_IN_GROUP));
        }

        return self::ids($list, 'customer_ids');
    }

    /**
     * @return list<int>
     *
     * @throws ScriptError
     */
    private static function ids(mixed $list, string $name): array
    {
        return \is_array($list) ? array_values(array_map(Ops::integer(...), $list)) : throw new ScriptError(\sprintf('%s is a list of ids.', $name));
    }

    /** What a coupon map may give, for shop.coupons.create. */
    private const array COUPON_KEYS = ['discount', 'amount', 'prefix', 'description', 'ends_at', 'uses', 'min_subtotal', 'product_ids', 'category_ids', 'exclude_sale_items', 'combines', 'first_order_only', 'group_ids'];

    /**
     * @param array<mixed> $map
     *
     * @throws ScriptError for a key the map may not have, or a discount there is not
     */
    public static function newCoupon(array $map, string $madeBy, ?\DateTimeImmutable $endsAt): NewCoupon
    {
        self::only($map, self::COUPON_KEYS, 'A coupon');
        $ids = static fn(string $key): array => self::ids($map[$key] ?? [], $key);

        return new NewCoupon(
            $madeBy,
            Discount::tryFrom(self::text($map['discount'] ?? '')) ?? throw new ScriptError('discount is one of: ' . implode(', ', array_column(Discount::cases(), 'value')) . '.'),
            self::text($map['amount'] ?? '0'),
            self::text($map['prefix'] ?? ''),
            self::text($map['description'] ?? ''),
            $endsAt,
            \array_key_exists('uses', $map) && $map['uses'] === null ? null : Ops::integer($map['uses'] ?? 1),
            self::optionalText($map['min_subtotal'] ?? null),
            $ids('product_ids'),
            $ids('category_ids'),
            Ops::flag($map['exclude_sale_items'] ?? false, 'exclude_sale_items'),
            Ops::flag($map['combines'] ?? false, 'combines'),
            Ops::flag($map['first_order_only'] ?? false, 'first_order_only'),
            $ids('group_ids'),
        );
    }

    /** @return array<string, mixed> */
    public static function orderQuote(OrderQuote $quote): array
    {
        return [
            'needs_shipping' => $quote->needsShipping,
            'shipping_options' => array_map(static fn(ShippingChoice $choice): array => ['id' => $choice->id, 'carrier' => $choice->carrier, 'name' => $choice->name, 'price' => Money::of($choice->price), 'tax' => Money::of($choice->tax), 'total' => Money::of($choice->total), 'to_pickup_point' => $choice->toPickupPoint], $quote->shippingOptions),
            'shipping_option' => $quote->shippingOption,
            'payments' => $quote->payments,
            'subtotal' => Money::of($quote->subtotal),
            'shipping' => Money::of($quote->shipping),
            'tax' => Money::of($quote->tax),
            'total' => Money::of($quote->total),
            'currency' => $quote->currency,
        ];
    }

    /** What shop.orders.create and shop.orders.quote take; another key is a misspelt one, and said so. */
    private const array ORDER_KEYS = ['email', 'customer_id', 'billing', 'shipping_address', 'items', 'shipping_option', 'payment', 'paid', 'note', 'fields', 'email_customer', 'test'];

    /**
     * `shop.orders.create({ email, customer_id, billing: { first_name, … }, shipping_address, items: [{ product_id,
     * quantity, option_ids, unit_price }], shipping_option, payment, paid, note, fields })` as a request.
     *
     * @param array<mixed> $map
     *
     * @throws ScriptError for a map that is not an order
     */
    public static function orderRequest(array $map): NewOrderRequest
    {
        self::only($map, self::ORDER_KEYS, 'An order');
        $billing = $map['billing'] ?? null;
        if (!\is_array($billing)) {
            throw new ScriptError('An order has a billing address: { first_name, last_name, street, city, postcode, country, state, phone }.');
        }
        $items = [];
        foreach (\is_array($map['items'] ?? null) ? $map['items'] : [] as $item) {
            if (!\is_array($item)) {
                throw new ScriptError('An order\'s items are maps: { product_id, quantity, option_ids, unit_price }.');
            }
            self::only($item, ['product_id', 'quantity', 'option_ids', 'unit_price'], 'An order\'s item');
            $optionIds = \is_array($item['option_ids'] ?? null) ? array_map(Ops::integer(...), array_values($item['option_ids'])) : [];
            $items[] = new NewOrderItem(Ops::integer($item['product_id'] ?? 0), Ops::integer($item['quantity'] ?? 1), $optionIds, self::amount($item['unit_price'] ?? null));
        }
        $fields = [];
        foreach (\is_array($map['fields'] ?? null) ? $map['fields'] : [] as $key => $value) {
            $fields[(string) $key] = \is_bool($value) || \is_int($value) ? $value : self::text($value);
        }
        $shipping = $map['shipping_address'] ?? null;

        return new NewOrderRequest(
            self::text($map['email'] ?? ''),
            self::orderAddress($billing),
            $items,
            \is_array($shipping) ? self::orderAddress($shipping) : null,
            isset($map['customer_id']) && $map['customer_id'] !== '' ? Ops::integer($map['customer_id']) : null,
            self::optionalText($map['shipping_option'] ?? null),
            self::optionalText($map['payment'] ?? null),
            Ops::flag($map['paid'] ?? false, 'paid'),
            self::text($map['note'] ?? ''),
            $fields,
            Ops::flag($map['email_customer'] ?? false, 'email_customer'),
            Ops::flag($map['test'] ?? false, 'test'),
        );
    }

    /** @param array<mixed> $map */
    private static function orderAddress(array $map): OrderAddress
    {
        self::only($map, ['first_name', 'last_name', 'street', 'city', 'postcode', 'country', 'state', 'phone'], 'An address');
        return new OrderAddress(self::text($map['first_name'] ?? ''), self::text($map['last_name'] ?? ''), self::text($map['street'] ?? ''), self::text($map['city'] ?? ''), self::text($map['postcode'] ?? ''), self::text($map['country'] ?? ''), self::optionalText($map['state'] ?? null), self::text($map['phone'] ?? ''));
    }

    /** @return array<string, mixed> */
    public static function address(OrderAddress $address): array
    {
        return ['first_name' => $address->firstName, 'last_name' => $address->lastName, 'street' => $address->street, 'city' => $address->city, 'postcode' => $address->postcode, 'country' => $address->country, 'state' => $address->state, 'phone' => $address->phone];
    }

    /** @return array<string, mixed> */
    public static function cart(CheckedCart $cart): array
    {
        return [
            'customer_id' => $cart->customerId,
            'currency' => $cart->currency,
            'lines' => array_map(static fn(CheckedLine $line): array => ['id' => $line->id, 'product_id' => $line->productId, 'variation_id' => $line->variationId, 'sku' => $line->sku, 'name' => $line->name, 'quantity' => $line->quantity, 'unit_price' => Money::of($line->unitPrice)], $cart->lines),
        ];
    }

    /** @return array<string, mixed> */
    public static function shownCart(ShownCart $cart): array
    {
        return [
            'items' => $cart->items,
            'subtotal' => Money::of($cart->subtotal),
            'currency' => $cart->currency,
            'orderable' => $cart->orderable,
            'lines' => array_map(static fn(ShownCartLine $line): array => [
                'id' => $line->id,
                'type' => $line->type,
                'product_id' => $line->productId,
                'variation_id' => $line->variationId,
                'sku' => $line->sku,
                'name' => $line->name,
                'quantity' => $line->quantity,
                'unit_price' => Money::of($line->unitPrice),
                'total' => Money::of($line->total),
                'changeable' => $line->changeable,
                'removable' => $line->removable,
                'problem' => $line->problem,
            ], $cart->lines),
        ];
    }

    /** @return array<string, mixed> */
    public static function feeQuery(FeeQuery $query): array
    {
        return [
            'items' => self::record($query->items),
            'subtotal' => Money::of($query->subtotal),
            'shipping' => Money::of($query->shipping),
            'shipping_option' => $query->shippingOption,
            'payment_method' => $query->paymentMethod,
            'country' => $query->country,
            'customer_id' => $query->customerId,
            'currency' => $query->currency,
        ];
    }

    /** @return array<string, mixed> */
    public static function priceQuery(PriceQuery $query): array
    {
        return [
            'product_id' => $query->productId,
            'variation_id' => $query->variationId,
            'quantity' => $query->quantity,
            'customer_id' => $query->customerId,
            'price' => Money::of($query->price),
            'regular_price' => Money::of($query->regularPrice),
            'currency' => $query->currency,
        ];
    }

    /** @return array<string, mixed> */
    public static function adjustmentQuery(AdjustmentQuery $query): array
    {
        return ['lines' => self::record($query->lines), 'currency' => $query->currency, 'customer_id' => $query->customerId, 'email' => $query->email, 'order_number' => $query->orderNumber, 'fields' => $query->fields];
    }

    /**
     * Any of the add-on API's records as a map: public properties as snake_case keys, moments as ISO 8601 text,
     * records inside it the same way. For the records a script reads but the shop names no amounts in.
     */
    public static function record(mixed $value): mixed
    {
        if (\is_array($value)) {
            return array_map(self::record(...), $value);
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format(\DATE_ATOM);
        }
        if ($value instanceof Money) {
            return $value;
        }
        if (\is_object($value)) {
            $map = [];
            foreach (new \ReflectionObject($value)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                $map[strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $property->getName()))] = self::record($property->getValue($value));
            }

            return $map;
        }

        return $value;
    }

    /** A script's text or money as the add-on API's amount string. */
    public static function amount(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof Money) {
            return $value->toFixed();
        }
        // A number as money() takes it, rounded to the ten-thousandth; what is no amount is the script's error.
        if (\is_float($value)) {
            $value = is_finite($value) ? number_format(round($value, Money::DECIMALS), Money::DECIMALS, '.', '') : 'not a number';
        }
        try {
            return Money::of(\OrillaCartExtensions\Scripting\Domain\Ops::text($value))->toFixed();
        } catch (\OrillaCartExtensions\Scripting\Domain\Refusal $e) {
            throw new \OrillaCartExtensions\Scripting\Domain\ScriptError($e->getMessage());
        }
    }

    public static function text(mixed $value): string
    {
        return \OrillaCartExtensions\Scripting\Domain\Ops::text($value);
    }

    public static function optionalText(mixed $value): ?string
    {
        return $value === null ? null : \OrillaCartExtensions\Scripting\Domain\Ops::text($value);
    }
}
