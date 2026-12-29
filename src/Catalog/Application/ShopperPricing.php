<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Domain\PricedItem;
use OrillaCart\Catalog\Domain\ShopperPrices;
use OrillaCart\Extension\Pricing\PriceAdjuster;
use OrillaCart\Extension\Pricing\PriceQuery;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Extension\ExtensionFailures;
use Psr\Log\LoggerInterface;

/**
 * An item's own price for one shopper: the price rules that hold for them, then each add-on's adjuster in turn,
 * rounded to the shop's decimals, so the price shown is the price charged. Options and bundles price on top of it.
 */
final readonly class ShopperPricing
{
    /** What a failure stops, and how an order goes on without the answer (ExtensionFailures). */
    private const string STOPS = 'no order with a product it cannot price can be placed';
    private const string WITHOUT = 'it was priced without it';

    /**
     * @param list<PriceAdjuster> $adjusters
     */
    public function __construct(
        private ShopperPrices $rules,
        private array $adjusters,
        private ?int $customerId,
        private string $currency,
        private LoggerInterface $logger,
        private int $decimals,
        private ExtensionFailures $failures,
    ) {}

    /**
     * The price of each of this many items.
     *
     * @param Money $price   today's price, on sale or not
     * @param Money $regular the price without a sale; today's when null
     */
    public function price(Money $price, PricedItem $item, int $quantity = 1, ?int $variationId = null, ?Money $regular = null): Money
    {
        return $this->priced($price, $item, $quantity, $variationId, $regular)[0];
    }

    /**
     * The price of each of this many items, and whether codes and automatic discounts still come off it.
     *
     * @return array{Money, bool}
     */
    public function priced(Money $price, PricedItem $item, int $quantity = 1, ?int $variationId = null, ?Money $regular = null): array
    {
        [$ruled, $coupons] = $this->rules->priced($price, $item, $quantity);

        return [$this->adjusted($ruled, $item->productId, $variationId, $quantity, $regular ?? $price)->rounded($this->decimals), $coupons];
    }

    /**
     * The price from each quantity where a rule changes it, for the product page.
     *
     * @return list<array{min_quantity: int, price: string}>
     */
    public function tiers(Money $price, PricedItem $item, ?int $variationId = null, ?Money $regular = null): array
    {
        return $this->rules->tiers($price, $item, fn(Money $ruled, int $quantity): Money => $this->adjusted($ruled, $item->productId, $variationId, $quantity, $regular ?? $price)->rounded($this->decimals));
    }

    /**
     * The quantities above this one where a rule may change the item's price.
     *
     * @return list<int>
     */
    public function tierQuantities(PricedItem $item, int $above): array
    {
        return $this->rules->tierQuantities($item, $above);
    }

    public function nextChange(PricedItem $item): ?\DateTimeImmutable
    {
        return $this->rules->nextChange($item);
    }

    private function adjusted(Money $price, int $productId, ?int $variationId, int $quantity, Money $regular): Money
    {
        foreach ($this->adjusters as $adjuster) {
            try {
                $answer = $adjuster->adjust(new PriceQuery($productId, $variationId, $quantity, $this->customerId, (string) $price, (string) $regular, $this->currency));
            } catch (\Throwable $e) {
                $this->logger->error('The price adjuster {adjuster} failed for product {product}: {message}', ['adjuster' => $adjuster->id(), 'product' => $productId, 'message' => $e->getMessage(), 'exception' => $e]);
                $this->failures->failed($adjuster, 'price_adjuster:' . $adjuster->id(), \sprintf('The price adjuster %s failed for product %d', $adjuster->id(), $productId), self::STOPS, self::WITHOUT);

                continue;
            }
            if ($answer === null) {
                continue;
            }
            if (preg_match('/^-?\d{1,11}(\.\d{1,' . Money::DECIMALS . '})?$/D', $answer) !== 1) {
                $this->logger->error('The price adjuster {adjuster} answered "{answer}" for product {product}, which is not a price; it is ignored.', ['adjuster' => $adjuster->id(), 'answer' => $answer, 'product' => $productId]);
                $this->failures->failed($adjuster, 'price_adjuster:' . $adjuster->id(), \sprintf('The price adjuster %s answered "%s" for product %d, which is not a price', $adjuster->id(), mb_substr($answer, 0, 40), $productId), self::STOPS, self::WITHOUT);

                continue;
            }
            $price = Money::of($answer)->atLeastZero();
        }

        return $price;
    }
}
