<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

use OrillaCart\Catalog\Application\Dto\GoodsCustoms;
use OrillaCart\Catalog\Application\Dto\QuotedBundleItem;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductCustoms;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Catalog\Domain\CustomsLack;
use OrillaCart\Extension\Shipping\CustomsDeclaration;
use OrillaCart\Extension\Shipping\CustomsGoods;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shipping\Application\Dto\CustomsLackView;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\ImportSchemes;

/**
 * The customs part of a parcel (design 97): what is declared of the goods it carries when it crosses a customs border.
 * The import scheme's number goes to the courier booked, and nowhere else.
 */
final readonly class CustomsContents
{
    public function __construct(
        private ImportSchemes $schemes,
        private ProductCustoms $customs,
        private ProductQuotes $products,
        private SettingsService $settings,
    ) {}

    /**
     * @param array<int, int> $sending quantities by line position
     *
     * @return CustomsDeclaration|null null when the parcel crosses no customs border
     */
    public function of(OrderView $order, array $sending): ?CustomsDeclaration
    {
        if (!$this->crossesBorder($order)) {
            return null;
        }
        $goods = [];
        foreach ($this->goods($order, $sending) as $one) {
            $of = $one['customs'];
            $goods[] = new CustomsGoods(
                $one['product'],
                $one['variation'],
                $one['name'],
                $one['quantity'],
                $of->description,
                $of->code,
                $of->originCountry,
                (string) $one['value']->proportion(Money::of('1'), Money::of((string) $one['quantity'])),
                (string) $one['value'],
                $of->weight,
                $of->sellerNumber,
                $of->partNumber,
                $of->barcode,
                $of->noBarcode,
            );
        }

        return new CustomsDeclaration($order->importScheme, $order->importNumber, $order->currency, $this->settings->current()->weightUnit, $goods);
    }

    /**
     * What the shop does not say of the goods, each product once; nothing for a parcel that crosses no border.
     *
     * @param array<int, int> $sending quantities by line position
     *
     * @return list<CustomsLackView>
     */
    public function lacking(OrderView $order, array $sending): array
    {
        $lacking = [];
        foreach ($this->crossesBorder($order) ? $this->goods($order, $sending) : [] as $one) {
            if ($one['customs']->lacks !== []) {
                $lacking["{$one['product']}:{$one['variation']}"] = new CustomsLackView($one['product'], $one['name'], array_map(static fn(CustomsLack $lack): string => $lack->value, $one['customs']->lacks));
            }
        }

        return array_values($lacking);
    }

    private function crossesBorder(OrderView $order): bool
    {
        $address = $order->shippingAddress ?? $order->billing;

        return $this->schemes->crossesBorder(new TaxAddress($address->country, $address->state, $address->postcode));
    }

    /**
     * The goods sent, a bundle as the products in it, its price shared among them by what each costs.
     *
     * @param array<int, int> $sending quantities by line position
     *
     * @return list<array{product: int, variation: ?int, name: string, quantity: positive-int, value: Money, customs: GoodsCustoms}>
     */
    private function goods(OrderView $order, array $sending): array
    {
        $goods = [];
        foreach ($sending as $position => $quantity) {
            $line = $order->lines[$position];
            $worth = SentWorth::of($order, $position, $quantity, false);
            $parts = [];
            try {
                $parts = $this->products->quote(new QuoteRequest($line->productId, $line->optionIds, bundleChoices: $line->bundleChoices))->contents;
            } catch (RuleViolation) {
                // A product changed since is declared as the order's line has it.
            }
            $items = $parts === []
                ? [[$line->productId, $line->variationId, $line->name, 1]]
                : array_map(static fn(QuotedBundleItem $item): array => [$item->productId, $item->variationId, $item->shopName ?? $item->name, $item->quantity], $parts);
            $values = $worth->sharedBy($parts === [] ? [Money::of('1')] : array_map(static fn(QuotedBundleItem $item): Money => Money::of($item->price), $parts));
            foreach ($items as $index => [$product, $variation, $name, $each]) {
                $customs = $this->customs->of($product, $variation);
                $count = $each * $quantity;
                // What is not sent crosses no border.
                if ($customs->ships && $count > 0) {
                    $goods[] = ['product' => $product, 'variation' => $variation, 'name' => $name, 'quantity' => $count, 'value' => $values[$index], 'customs' => $customs];
                }
            }
        }

        return $goods;
    }
}
