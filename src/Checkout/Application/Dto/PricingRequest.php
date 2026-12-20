<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Checkout\Domain\Tax;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\LineTaxView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tax\Application\Dto\ImportDecision;
use OrillaCart\Tax\Application\Dto\ReverseCharge;
use OrillaCart\Tax\Application\Dto\TaxAddress;

/**
 * What OrderPricing prices, the only way in to it: a cart (forCart()), an order as it was kept (forOrder()) or the
 * shop's own order (forManual()), then changed with the with…() methods. Built only so, a part cannot be left out by
 * the caller: an order priced again carries its kept prices, changes, charges, answers, gift and add-on lines, reverse
 * charge and import decision, whoever prices it (editing it, paying it again).
 *
 * @phpstan-type PricingItem array{product_id: int, option_ids: list<int>, bundle_choices?: list<int>, quantity: int, unit_price?: ?string, given?: ?string, own?: bool, set?: bool, add_on?: array{type: string, label: string}|null, extra?: string, personalisation?: list<array{id: string, label: string, answer: string, value: string, price: ?string, upload_id: ?int}>, value?: string}
 * @phpstan-type PricingChange array{kind: string, source: string, label: string, amount: string, line: ?int, reason: ?string, change: ?string}
 * @phpstan-type PricingCharge array{label: string, amount: string, quantity: int, taxable: bool, tax_group_id: ?int, source: string, given?: bool, for_product_ids?: list<int>}
 */
final readonly class PricingRequest
{
    /**
     * @param list<PricingItem>     $items   unit_price: one the order kept or the shop set, what the customer pays; given:
     *                                       the code of the discount that gives it; own: the shopper's own item a coupon made
     *                                       free; extra: what the answers to the product's forms add to each; value: what one
     *                                       is worth as goods, without tax, as the order kept it (for import schemes)
     * @param list<string>          $codes   coupon codes; those that do not hold are left out, with the reason
     * @param list<string>|null     $automatic the automatic discounts that may apply, by code; null for the shop's now
     * @param list<PricingChange>   $changes the shop's and add-ons' changes to the prices besides coupons, for a line by its
     *                                       index among the items, or for the whole order (line null)
     * @param list<PricingCharge>   $charges prices of their own, with no product; given: as the customer pays it already
     * @param array<string, string> $fields  the answers to checkout's questions, by field id, for the order adjusters
     */
    private function __construct(
        public array $items,
        public array $codes = [],
        public ?int $customerId = null,
        /** What the order is priced in; null for the shop's own currency. Unit prices given are in it already. */
        public ?string $currency = null,
        public ?TaxAddress $shipping = null,
        public ?TaxAddress $billing = null,
        public ?string $shippingOption = null,
        /** The customer's, for limits per customer, once known. */
        public ?string $email = null,
        /** The order priced again; null for a new one. */
        public ?int $orderId = null,
        /** The business customer's VAT number as checked; whether the goods go under it too is decided in pricing. */
        public ReverseCharge $reverseCharge = new ReverseCharge(false),
        /** The way to pay chosen, for its fee. */
        public ?string $payment = null,
        public array $changes = [],
        public ?array $automatic = null,
        /** The items and what the coupons take off them only: no shipping, fees or tax service (GivenItems). */
        public bool $itemsOnly = false,
        public array $charges = [],
        public array $fields = [],
        /** The import decision the order was made on, kept while its goods are the same; null to decide it now. */
        public ?ImportDecision $import = null,
        /** The order as kept, for the edits of its items and charges. */
        private ?OrderView $kept = null,
        /** What services outside the shop answered, gathered before a transaction; null to ask them as needed. */
        public ?OutsideAnswers $answers = null,
        /** The moment it is priced at: its prices, sales, coupons' dates and the day taxed (PLAN 1129); null for now. */
        public ?\DateTimeImmutable $at = null,
    ) {}

    /** A cart's lines, codes and charges, as checkout and the cart price them. */
    public static function forCart(CartContents $contents, ?int $customerId, string $currency): self
    {
        return new self(array_map(self::cartItem(...), $contents->lines), $contents->coupons, $customerId, $currency, charges: $contents->charges);
    }

    /**
     * An order as it was kept: its items at their kept prices, gift and add-on lines as they were, its codes and its
     * own automatic discounts, the shop's and add-ons' changes, its charges, the answers to checkout's questions, its
     * currency, way to pay, addresses and way to ship, its reverse charge and the import decision it was made on.
     * Priced unchanged, it comes to what the order says.
     */
    /**
     * @param array<string, string> $fields the order's answers as the form sent them (CheckoutFields::keptValues())
     */
    public static function forOrder(OrderView $order, array $fields): self
    {
        $codes = [];
        $automatic = [];
        foreach ($order->discounts as $discount) {
            if ($discount->automatic) {
                $automatic[] = $discount->code;
            } else {
                $codes[] = $discount->code;
            }
        }
        $items = array_map(static fn(OrderLineView $line): array => self::keptItem($order, $line), array_values($order->lines));

        return new self(
            $items,
            $codes,
            $order->customerId,
            $order->currency,
            self::taxAddress($order->shippingAddress ?? $order->billing),
            self::taxAddress($order->billing),
            $order->shippingOption,
            $order->email,
            $order->number,
            new ReverseCharge($order->reverseCharge, $order->vatNumber),
            $order->paymentGateway,
            self::changesOf($order, array_keys($order->lines)),
            $automatic,
            charges: self::chargesOf($order),
            fields: $fields,
            import: $order->importScheme === null ? new ImportDecision() : new ImportDecision($order->importScheme, $order->importNumber, $order->importNumber !== null),
            kept: $order,
        );
    }

    /**
     * The shop's own order, as it takes one for a customer: its items, with the unit prices the shop set where it set
     * them, in the shop's currency.
     *
     * @param list<EditedItem> $items
     */
    public static function forManual(array $items, ?int $customerId, ?string $email): self
    {
        return new self(array_map(self::newItem(...), $items), customerId: $customerId, email: $email);
    }

    /** Taxed and shipped to these addresses: goods where they go, the rest where the buyer is billed. */
    public function to(?TaxAddress $shipping, ?TaxAddress $billing): self
    {
        return clone($this, ['shipping' => $shipping, 'billing' => $billing]);
    }

    /** Shipped the way chosen (or, when it is not offered, the first). */
    public function shippedBy(?string $option): self
    {
        return clone($this, ['shippingOption' => $option]);
    }

    /** Paid the way chosen, for its fee. */
    public function paidBy(?string $payment): self
    {
        return clone($this, ['payment' => $payment]);
    }

    /** Priced from these answers of the services outside the shop: gathered now, or sealed for a transaction. */
    public function answeredBy(OutsideAnswers $answers): self
    {
        return clone($this, ['answers' => $answers]);
    }

    /** Priced at this moment, every part of it: what a pricing is given once it begins (OrderPricing::price()). */
    public function at(\DateTimeImmutable $moment): self
    {
        return clone($this, ['at' => $moment]);
    }

    /** For a customer known by their email: limits per customer and first orders. */
    public function byEmail(?string $email): self
    {
        return clone($this, ['email' => $email]);
    }

    /** A business buying with its VAT number: services under the reverse charge, goods as pricing decides. */
    public function underReverseCharge(ReverseCharge $reverse): self
    {
        return clone($this, ['reverseCharge' => $reverse]);
    }

    /** @param array<string, string> $fields the answers to checkout's questions, by field id */
    public function answering(array $fields): self
    {
        return clone($this, ['fields' => $fields]);
    }

    /** @param list<string> $codes */
    public function withCodes(array $codes): self
    {
        return clone($this, ['codes' => $codes]);
    }

    /** @param list<string> $automatic the automatic discounts that may apply, by code */
    public function onlyAutomatic(array $automatic): self
    {
        return clone($this, ['automatic' => $automatic]);
    }

    /**
     * Other lines of the same cart: as written when a coupon makes some of them free, or those a coupon would give.
     *
     * @param list<PricingItem> $items
     */
    public function withLines(array $items): self
    {
        return clone($this, ['items' => $items]);
    }

    /** The items and the coupons' discounts only: no shipping, fees or tax service asked. */
    public function itemsOnly(): self
    {
        return clone($this, ['itemsOnly' => true]);
    }

    /**
     * The order's items as the shop edits them: a kept line keeps its answers, its gift or add-on type and its changes
     * at its new place; a line no longer kept loses its own changes. The import decision stays while the goods are the
     * same.
     */
    public function withEdits(EditOrderItems $command): self
    {
        $order = $this->kept;
        if ($order === null) {
            return clone($this, ['items' => self::forManual($command->items, null, null)->items, 'shippingOption' => $command->shippingOption]);
        }
        $kept = [];
        $items = [];
        $same = \count($command->items) === \count($order->lines);
        foreach ($command->items as $index => $item) {
            $line = $item->line === null ? null : $order->lines[$item->line] ?? null;
            if ($line !== null && $line->productId === $item->productId) {
                $kept[$item->line] = $index;
                $was = self::keptItem($order, $line);
                $unchanged = $item->unitPrice === $line->unitPrice && $item->quantity === $line->quantity && $item->optionIds === $line->optionIds && $item->bundleChoices === $line->bundleChoices;
                $same = $same && $unchanged && $item->line === $index;
                if ($item->unitPrice !== $line->unitPrice) {
                    // At another price: what it is worth as goods is not what the order kept, and the price is the
                    // shop's (or the catalog's again, without one).
                    unset($was['value']);
                    $was['set'] = $item->unitPrice !== null;
                }
                $items[] = ['option_ids' => $item->optionIds, 'bundle_choices' => $item->bundleChoices, 'quantity' => $item->quantity, 'unit_price' => $item->unitPrice] + $was;
            } else {
                $same = false;
                $items[] = self::newItem($item);
            }
        }

        return clone($this, ['items' => $items, 'changes' => self::changesOf($order, $kept), 'shippingOption' => $command->shippingOption, 'import' => $same ? $this->import : null]);
    }

    /**
     * The order's items at the catalog's prices now, but those whose price the shop set: as the shop would sell them
     * today. Paying a failed order again goes by it, so a price raised since is not paid at the old one.
     */
    public function atCatalogPrices(): self
    {
        $items = array_map(static function (array $item): array {
            if (!($item['set'] ?? false)) {
                unset($item['unit_price'], $item['value']);
            }

            return $item;
        }, $this->items);

        return clone($this, ['items' => $items]);
    }

    /**
     * Another change to the price besides the order's own.
     *
     * @param PricingChange $change
     */
    public function plusChange(array $change): self
    {
        return clone($this, ['changes' => [...$this->changes, $change]]);
    }

    /** The order's changes but the one with this key. */
    public function withoutChange(string $change): self
    {
        return clone($this, ['changes' => array_values(array_filter($this->changes, static fn(array $kept): bool => $kept['change'] !== $change))]);
    }

    /**
     * Another charge besides the order's own.
     *
     * @param PricingCharge $charge
     */
    public function plusCharge(array $charge): self
    {
        return clone($this, ['charges' => [...$this->charges, $charge]]);
    }

    /** The order's charges but the one at the place. */
    public function withoutCharge(int $position): self
    {
        return $this->kept === null ? $this : clone($this, ['charges' => self::chargesOf($this->kept, $position)]);
    }

    /**
     * An item of the order as kept: its price, what it is (given by a discount, the shopper's own made free, an
     * add-on's), its answers, and what one is worth as goods, without the tax it carries.
     *
     * @return PricingItem
     */
    private static function keptItem(OrderView $order, OrderLineView $line): array
    {
        $unit = Money::of($line->unitPrice);
        // Paid with tax in it: its goods are worth it without the rates it carries (not the shop's: an export carries none).
        $charged = array_values(array_filter($line->taxes, static fn(LineTaxView $tax): bool => !$tax->exempt));
        $value = $order->pricesIncludeTax && $charged !== [] ? Tax::without($unit, array_map(static fn(LineTaxView $tax): Tax => new Tax($tax->name . '|' . $tax->percent, $tax->name, $tax->percent, $tax->compound), $charged)) : $unit;

        return [
            'product_id' => $line->productId,
            'option_ids' => $line->optionIds,
            'bundle_choices' => $line->bundleChoices,
            'quantity' => $line->quantity,
            'unit_price' => $line->unitPrice,
            'given' => $line->givenBy['code'] ?? null,
            'own' => $line->givenBy['own'] ?? false,
            'set' => $line->priceSet,
            'add_on' => $line->addOn,
            'personalisation' => $line->personalisation,
            'extra' => (string) array_reduce($line->personalisation, static fn(Money $sum, array $answer): Money => $answer['price'] === null ? $sum : $sum->add(Money::of($answer['price'])), Money::zero()),
            'value' => (string) $value,
        ];
    }

    /**
     * An item the shop names: its unit price, where it gives one, is the shop's.
     *
     * @return PricingItem
     */
    private static function newItem(EditedItem $item): array
    {
        return ['product_id' => $item->productId, 'option_ids' => $item->optionIds, 'bundle_choices' => $item->bundleChoices, 'quantity' => $item->quantity, 'unit_price' => $item->unitPrice, 'set' => $item->unitPrice !== null];
    }

    /**
     * @param array{line: int, product_id: int, option_ids: list<int>, bundle_choices: list<int>, quantity: int, extra: string, personalisation: list<array{id: string, label: string, answer: string, value: string, price: ?string, upload_id: ?int}>, given: ?string, add_on: array{type: string, label: string}|null} $line
     *
     * @return PricingItem
     */
    private static function cartItem(array $line): array
    {
        return ['product_id' => $line['product_id'], 'option_ids' => $line['option_ids'], 'bundle_choices' => $line['bundle_choices'], 'quantity' => $line['quantity'], 'extra' => $line['extra'], 'personalisation' => $line['personalisation'], 'given' => $line['given'], 'add_on' => $line['add_on']];
    }

    /**
     * The shop's and add-ons' changes to the order's prices, as pricing takes them again: one for a kept item at its
     * new place, one for the whole order with its whole amount, each with its key. An item no longer kept loses its
     * own; the add-ons' order adjusters work theirs out again.
     *
     * @param array<int, int> $kept the new place of each kept item, by its place in the order
     *
     * @return list<PricingChange>
     */
    private static function changesOf(OrderView $order, array $kept): array
    {
        $changes = [];
        foreach ($order->priceChanges as $change) {
            if (!$change->removable || ($change->line !== null && !isset($kept[$change->line]))) {
                continue;
            }
            $changes[] = ['kind' => $change->kind, 'source' => $change->source, 'label' => $change->label, 'amount' => $change->amount, 'line' => $change->line === null ? null : $kept[$change->line], 'reason' => $change->reason, 'change' => $change->change];
        }

        return $changes;
    }

    /**
     * The order's charges as pricing takes them again: so much each as the customer pays it, but the one at the place
     * left out.
     *
     * @return list<PricingCharge>
     */
    private static function chargesOf(OrderView $order, ?int $without = null): array
    {
        $charges = [];
        foreach ($order->charges as $line) {
            if ($line->type === 'charge' && $line->charge !== null && $line->position !== $without) {
                $charges[] = ['label' => $line->name, 'amount' => $line->unitPrice, 'quantity' => $line->quantity, 'taxable' => $line->charge['taxable'], 'tax_group_id' => $line->charge['tax_group_id'], 'source' => $line->charge['source'], 'given' => true, 'for_product_ids' => $line->charge['for_product_ids']];
            }
        }

        return $charges;
    }

    private static function taxAddress(AddressData $address): TaxAddress
    {
        return new TaxAddress($address->country, $address->state, $address->postcode, $address->city, $address->street);
    }
}
