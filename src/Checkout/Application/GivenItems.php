<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartCodes;
use OrillaCart\Cart\Application\CartReads;
use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Domain\GivenItem;
use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Application\Dto\WrittenLines;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tax\Application\Dto\TaxAddress;

/**
 * The items coupons give, kept in the cart as lines of their own (a free gift, the items buy-get gives free): what
 * the shopper's own items earn, priced as checkout prices them, for sale in that quantity besides those ordered,
 * and free once added. Kept in step whenever the cart changes, and at checkout with the address and email given.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class GivenItems
{
    public function __construct(
        private CartReads $carts,
        private CartCodes $codes,
        private OrderPricing $pricing,
        private ProductQuotes $quotes,
        private Currencies $currencies,
        private Discounts $discounts,
    ) {}

    /**
     * @param TaxAddress|null $at    where the order goes, or the estimate's address
     * @param string|null     $email the customer's, once given: for discounts some customers only get
     *
     * @return bool whether the cart changed
     */
    public function keep(int $cartId, ?TaxAddress $at, ?string $email = null): bool
    {
        $contents = $this->carts->contentsById($cartId);
        if ($contents === null) {
            return false;
        }
        try {
            $items = $this->earned($contents, $at, $email);
        } catch (RuleViolation) {
            // An item no longer sold, or not in that quantity: the cart says why, and keeps what it gives.
            return false;
        }

        return $this->codes->keepGiven($cartId, $items);
    }

    /**
     * The cart's lines with what a coupon made free written as given: the shopper put the gift in the cart
     * themselves, or three lamps where the third is free, and the coupon took the whole price of those items off.
     * They are items it gave as much as those the shop adds, and the order says so, for what becomes of them when
     * the items they came with go back. A line is split where only some of it is free, and among the coupons that
     * made some of it free. Written so, they are still the shopper's own (`own`): they count towards the order's
     * size and towards prices by quantity, as they did when the order was priced.
     *
     * @param list<array{product_id: int, option_ids: list<int>, bundle_choices?: list<int>, quantity: int, unit_price?: ?string, given?: ?string, own?: bool, add_on?: array{type: string, label: string}|null, extra?: string, personalisation?: list<array{id: string, label: string, answer: string, value: string, price: ?string, upload_id: ?int}>}> $lines as priced
     * @param Priced $priced
     *
     * @return ?WrittenLines null when nothing of the shopper's own was made free
     */
    public function ownAsGiven(array $lines, array $priced): ?WrittenLines
    {
        $given = [];
        foreach ($priced['discounts']->coupons as $coupon) {
            foreach ($coupon->freeUnits as $index => $units) {
                $line = $priced['lines'][$index] ?? null;
                if ($line === null || $line['given'] !== null || $line['total']->isZero() || !isset($lines[$index]) || ($lines[$index]['add_on'] ?? null) !== null) {
                    continue;
                }
                $taken = array_sum($given[$index] ?? []);
                if ($taken < $line['quantity']) {
                    $given[$index][$coupon->code] = min($units, $line['quantity'] - $taken);
                }
            }
        }
        if ($given === []) {
            return null;
        }
        $written = [];
        foreach ($lines as $index => $line) {
            if (!isset($given[$index])) {
                $written[] = $line;
                continue;
            }
            // At the price each item has in the order as priced: a price by quantity counts the free ones too,
            // as the shopper bought them together.
            $line = ['unit_price' => $priced['lines'][$index]['unit_price']] + $line;
            $paid = $line['quantity'] - array_sum($given[$index]);
            if ($paid > 0) {
                $written[] = ['quantity' => $paid] + $line;
            }
            foreach ($given[$index] as $code => $units) {
                $written[] = ['quantity' => $units, 'given' => (string) $code, 'own' => true] + $line;
            }
        }

        return new WrittenLines($written);
    }

    /**
     * @return list<GivenItem>
     *
     * @throws RuleViolation
     */
    private function earned(CartContents $contents, ?TaxAddress $at, ?string $email): array
    {
        $own = array_values(array_filter($contents->lines, static fn(array $line): bool => $line['given'] === null));
        // Priced only when a coupon could give something: pricing may ask a tax service.
        if ($own === [] || !$this->discounts->mayGiveItems($contents->coupons)) {
            return [];
        }
        $currency = $this->currencies->current();
        $priced = $this->price($own, $contents, $at, $email, $currency);
        $items = [];
        $lines = [];
        foreach ($priced['discounts']->gifts as $gift) {
            $same = array_values(array_filter($own, static fn(array $line): bool => $line['product_id'] === $gift['productId']));
            // One of a product ordered is as the shopper chose it there, unless they chose what costs more: the
            // gift is the product as the shop sells it, and what they made dearer is theirs to pay.
            $chosen = array_values(array_filter($priced['lines'], static fn(array $line): bool => $line['given'] === null && $line['quote']->productId === $gift['productId'] && OrderPricing::plain($line)))[0] ?? null;
            $options = $chosen['option_ids'] ?? [];
            $choices = $chosen['bundle_choices'] ?? [];
            $quantity = $gift['quantity'] + array_sum(array_map(static fn(array $line): int => $line['quantity'], $same));
            try {
                $quote = $this->quotes->quote(new QuoteRequest($gift['productId'], $options, $quantity, $contents->customerId, $choices));
            } catch (NotFound|RuleViolation) {
                continue;
            }
            if ($quote->forSale && ($quote->available === null || $quote->available >= $quantity)) {
                $items[] = new GivenItem($gift['code'], $gift['description'], $gift['productId'], $options, $choices, $gift['quantity']);
                $lines[] = ['product_id' => $gift['productId'], 'option_ids' => $options, 'bundle_choices' => $choices, 'quantity' => $gift['quantity'], 'given' => $gift['code']];
            }
        }
        if ($items === []) {
            return [];
        }
        // Added, they must come free: a coupon may leave one out after all (as on sale), and the shopper did not
        // choose to pay for it.
        $withGiven = $this->price([...$own, ...$lines], $contents, $at, $email, $currency);
        if (!OrderPricing::unearnedGiven($withGiven, $this->currencies->decimals($currency))) {
            return $items;
        }
        $free = [];
        foreach ($items as $item) {
            $alone = $this->price([...$own, ...array_values(array_filter($lines, static fn(array $line): bool => $line['given'] === $item->code))], $contents, $at, $email, $currency);
            if (!OrderPricing::unearnedGiven($alone, $this->currencies->decimals($currency))) {
                $free[] = $item;
            }
        }

        return $free;
    }

    /**
     * @param list<array{product_id: int, option_ids: list<int>, bundle_choices?: list<int>, quantity: int, given?: ?string, own?: bool, extra?: string, personalisation?: list<array{id: string, label: string, answer: string, value: string, price: ?string, upload_id: ?int}>}> $lines
     *
     * @return Priced
     *
     * @throws RuleViolation
     */
    private function price(array $lines, CartContents $contents, ?TaxAddress $at, ?string $email, string $currency): array
    {
        return $this->pricing->price(PricingRequest::forCart($contents, $contents->customerId, $currency)->withLines($lines)->to($at, $at)->byEmail($email)->itemsOnly());
    }
}
