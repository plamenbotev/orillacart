<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Checkout\Application\Dto\CheckoutFeeView;
use OrillaCart\Checkout\Application\Dto\CheckoutLineView;
use OrillaCart\Checkout\Application\Dto\CheckoutTaxView;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\OrderQuoteView;
use OrillaCart\Checkout\Application\Dto\OutsideAnswers;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Application\Dto\QuoteOrder;
use OrillaCart\Checkout\Domain\BilledTax;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Extension\Checkout\FieldContext;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\NewOrder;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Application\PaidOnWord;
use OrillaCart\Ordering\Domain\WhoIsTold;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * Orders the shop takes itself, as on the phone or in person: priced and stocked as checkout does, for a
 * customer's account or a guest, to any country, paid already or waiting for the payment.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class ManualOrders
{
    public function __construct(
        private OrderPricing $pricing,
        private PricedOrderLines $orderLines,
        private OrderService $orders,
        private OrderPayments $payments,
        private PaymentOptions $paymentOptions,
        private AddressRules $addresses,
        private CustomerService $customers,
        private SettingsService $settings,
        private Transactions $transactions,
        private Discounts $discounts,
        private ExtensionFailures $failures,
        private Languages $languages,
        private VatNumbers $vatNumbers,
        private CheckoutFields $fields,
        private PaidOnWord $paidOnWord,
    ) {}

    /**
     * @throws NotFound              for a customer who is not one of the shop's
     * @throws CheckoutRuleViolation for items not sold or not available in that quantity
     */
    public function quote(QuoteOrder $query): OrderQuoteView
    {
        // Priced as the customer is (their groups, exemptions): only for one of the shop's own customers.
        if ($query->customerId !== null && !$this->customers->isCustomer($query->customerId)) {
            throw new CustomerNotFound($query->customerId);
        }
        $shipping = $query->shippingCountry === null ? null : new TaxAddress($query->shippingCountry, $query->shippingState, $query->shippingPostcode);
        $billing = $query->billingCountry === null ? $shipping : new TaxAddress($query->billingCountry, $query->billingState, $query->billingPostcode);
        // Priced as checkout prices it: services under the VAT number's reverse charge, goods as pricing decides.
        $priced = $this->pricing->price(PricingRequest::forManual($query->items, $query->customerId, $query->email)->to($shipping ?? $billing, $billing)->shippedBy($query->shippingOption)->paidBy($query->payment)->answering(CheckoutFields::asText($query->fields))->underReverseCharge($this->vatNumbers->reverseCharge($billing?->country, $query->vatNumber)));
        $reverse = $priced['reverse_charge'];
        $bill = $priced['bill'];
        $currency = $this->settings->current()->currency;

        return new OrderQuoteView(
            array_map(static fn(array $line): CheckoutLineView => new CheckoutLineView(
                $line['quote']->name,
                OrderPricing::options($line['quote']),
                $line['quantity'],
                $line['unit_price'],
                (string) $line['total'],
                (string) $line['tax'],
                $line['quote']->shownBackorder($line['quantity']),
            ), $priced['lines']),
            $priced['needs_shipping'],
            $priced['options'],
            $priced['chosen']?->id,
            $this->paymentOptions->available($billing?->country, $currency),
            array_map(static fn(BilledTax $tax): CheckoutTaxView => new CheckoutTaxView($tax->name, $tax->percent, (string) $tax->items, (string) $tax->shipping, (string) $tax->total()), $bill->taxes()),
            (string) $bill->subtotal(),
            (string) $bill->itemsTax(),
            (string) $bill->shipping(),
            (string) $bill->shippingTax(),
            (string) $bill->total(),
            $currency,
            $this->pricing->pickupPoints($priced, $query->shippingCountry ?? $query->billingCountry, $query->shippingPostcode),
            (string) $bill->discount(),
            $this->pricing->discounts($priced),
            array_map(static fn(array $fee): CheckoutFeeView => new CheckoutFeeView($fee['label'], (string) $fee['amount']), $bill->fees()),
            (string) $bill->feesTax(),
            $reverse->applies,
            $reverse->message,
        );
    }

    /**
     * @throws NotFound              for a customer who is not one of the shop's: no order is made for the site's
     *                               staff, or on a network for a user of another site
     * @throws CheckoutRuleViolation for an unknown address, items that cannot be ordered, stock that ran out,
     *                               a missing shipping rate, a payment method the shop does not offer, or
     *                               a price an add-on that fails closed could not set; or for one placed as paid
     *                               that nobody's word is enough for, or not this person's (PaidOnWord)
     *
     * @param int|null $userId who takes the order; null for an add-on
     */
    public function create(CreateOrder $command, ?int $userId): OrderView
    {
        $test = $command->test;
        if ($command->customerId !== null) {
            // An order of a customer made to try the shop out is a test order too (design 62).
            $test = $this->customers->customer($command->customerId)->test || $test;
        }
        $billingAddress = $this->addresses->require($command->billing, 'billing', soldToCountry: false);
        $shippingAddress = $command->shippingAddress === null ? $billingAddress : $this->addresses->require($command->shippingAddress, 'shipping', soldToCountry: false);
        $currency = $this->settings->current()->currency;
        if ($command->payment !== null && !$this->paymentOptions->isAvailable($command->payment, $billingAddress->country, $currency)) {
            throw new CheckoutRuleViolation('The shop does not offer this payment method for the billing country.', 'orillacart_payment_required');
        }

        // Priced as checkout prices it: services under the VAT number's reverse charge, goods as pricing decides. The
        // VAT register, the courier and the tax service are asked before the transaction, never in it (design 79):
        // priced here first, refused before anything changes, and priced in it again from their answers.
        $answers = OutsideAnswers::gathering();
        $failed = $this->failures->mark();
        $request = PricingRequest::forManual($command->items, $command->customerId, $command->email)
            ->to(
                new TaxAddress($shippingAddress->country, $shippingAddress->state, $shippingAddress->postcode, $shippingAddress->city, $shippingAddress->street),
                new TaxAddress($billingAddress->country, $billingAddress->state, $billingAddress->postcode, $billingAddress->city, $billingAddress->street),
            )
            ->shippedBy($command->shippingOption)
            ->paidBy($command->payment)
            ->answering(CheckoutFields::asText($command->fields))
            ->underReverseCharge($this->vatNumbers->reverseCharge($billingAddress->country, $command->vatNumber))
            ->answeredBy($answers);
        $first = $this->pricing->price($request);
        $this->pricing->pickupPoint($first, $shippingAddress->country, $shippingAddress->postcode, $command->pickupPoint);
        $answers->seal();
        // Asked of the products as priced, whichever language's the caller named.
        $refusal = $command->paid && !$test ? $this->paidOnWord->refusal(array_map(static fn(array $line): int => $line['quote']->productId, $first['lines']), $userId) : null;
        if ($refusal !== null) {
            throw new CheckoutRuleViolation($refusal, 'orillacart_not_paid_on_word');
        }
        // In the site's language, which the order has for its emails, whichever the admin's is (design 51).
        $order = $this->languages->in(null, fn(): OrderView => $this->placed($command, $request, $billingAddress, $shippingAddress, $userId, $failed, $test, $first));

        return $this->orders->order($order->number);
    }

    /**
     * @param Priced $first the order as priced before its transaction
     */
    private function placed(CreateOrder $command, PricingRequest $request, AddressData $billingAddress, AddressData $shippingAddress, ?int $userId, int $failed, bool $test, array $first): OrderView
    {
        $currency = $this->settings->current()->currency;
        // The answers checked as at checkout, before the transaction, as an add-on may ask another server: a required
        // question unanswered refuses the order.
        [$answers, $shopAnswers] = $this->fields->answers($command->fields, new FieldContext($command->email, $billingAddress->country, $first['needs_shipping'] ? $shippingAddress->country : null, $command->customerId), array_map(static fn(array $line): ItemQuote => $line['quote'], $first['lines']), $first['needs_shipping']);

        return $this->transactions->run(function () use ($command, $request, $billingAddress, $shippingAddress, $currency, $userId, $failed, $test, $first, $answers, $shopAnswers): OrderView {
            // The rows it will change, locked before pricing reads them, in the order every order locks them: the
            // items' stock, the customer's turn at a first order, the coupons (PLAN 1146, 1127).
            $this->orderLines->lockStock($first);
            $this->discounts->lockFor([], $command->customerId, $command->email);
            $priced = $this->pricing->price($request);
            $reverse = $priced['reverse_charge'];
            if ($this->failures->closedSince($failed)) {
                throw new CheckoutRuleViolation('Some prices cannot be worked out right now: an add-on that sets them failed. Try again in a moment.', 'orillacart_prices_unavailable');
            }
            if (!CheckoutShipping::matches($priced, $command->shippingOption)) {
                throw new CheckoutRuleViolation($priced['options'] === [] ? 'The order cannot be shipped to this address.' : 'Choose how the order ships.', 'orillacart_shipping_required');
            }
            $bill = $priced['bill'];
            $pickupPoint = $this->pricing->pickupPoint($priced, $shippingAddress->country, $shippingAddress->postcode, $command->pickupPoint);

            $order = $this->orders->place(new NewOrder(
                $command->customerId,
                $command->email,
                $billingAddress,
                $priced['needs_shipping'] ? $shippingAddress : null,
                $this->orderLines->orderLines($priced),
                $this->pricing->shipping($priced, $pickupPoint),
                (string) $bill->total(),
                $currency,
                $command->payment,
                $command->payment === null ? '' : $this->paymentOptions->name($command->payment),
                $command->payment === null ? '' : $this->paymentOptions->receiptNote($command->payment),
                $command->note,
                $answers,
                $bill->includesTax(),
                vatNumber: $reverse->number,
                reverseCharge: $reverse->applies,
                // The site's language, which the order was taken in: what its emails and invoices are written in.
                locale: $this->languages->current(),
                taxExemption: $this->pricing->exemption($priced),
                taxProvider: $this->pricing->taxProvider($priced),
                importScheme: $priced['import']->scheme,
                importNumber: $priced['import']->charges ? $priced['import']->number : null,
                shopFields: $shopAnswers,
                test: $test,
            ));
            // The shop's automatic discounts count their uses as at checkout; the shop enters no codes.
            $this->discounts->redeem($order->number, $priced['discounts']->coupons, $command->customerId, $command->email);
            // With the order, all or nothing: an order taken is never left without its note and its status.
            $this->orders->addNote($order->number, new AddOrderNote('Taken by the shop.'), $userId);
            foreach ($this->failures->since($failed) as $failure) {
                $this->orders->note($order->number, $failure, false);
            }
            if ($command->paid || Money::of($order->total)->isZero()) {
                $this->payments->markPaid($order->number, null, 'Paid when the shop took the order.', told: WhoIsTold::customerIf($command->emailCustomer));
            } else {
                $this->payments->hold($order->number, 'Waiting for the payment.', told: WhoIsTold::customerIf($command->emailCustomer));
            }

            return $order;
        });
    }

}
