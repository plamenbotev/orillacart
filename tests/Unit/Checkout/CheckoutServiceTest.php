<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Extension\Pricing\Adjustment;
use OrillaCart\Extension\Pricing\AdjustmentQuery;
use OrillaCart\Extension\Pricing\OrderAdjuster;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Geography\Domain\PostcodeFormat;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Ordering\Application\OrderSummaries;
use OrillaCart\Ordering\Domain\Event\OrderPlaced;
use OrillaCart\Ordering\Domain\OrderSearch;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Payment\Domain\PaymentNotFound;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Settings\Application\Dto\UpdateLegalSettings;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveRange;
use OrillaCart\Shipping\Application\Dto\SaveShippingClass;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tax\Application\Dto\SaveTaxGroup;
use OrillaCart\Tax\Application\Dto\SaveTaxRate;
use OrillaCart\Tax\Domain\TaxBasis;
use OrillaCart\Tax\Domain\TaxSettings;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class CheckoutServiceTest extends TestCase
{
    private TestShop $shop;
    private int $courier;
    private int $room;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $vat = $this->shop->taxGroups->create(new SaveTaxGroup('Standard'))->id;
        $this->shop->taxGroups->addRate($vat, new SaveTaxRate('BG', null, '20', 'VAT'));
        $this->shop->taxSettings->save(new TaxSettings(TaxBasis::ShippingAddress, $vat));

        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5'));
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->content->add(30, 'Sticker');
        $this->shop->products->save(30, new SaveProduct('0', 'virtual'));
        $this->room = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        $this->shop->stock->setLevels(StockItemRef::product(10), new SetStockLevels([new SetStockLevel($this->room, 3)]));

        $this->courier = $this->shop->carriers->create(new SaveCarrier('Courier', rates: [new SaveShippingRate('Bulgaria', '5', regions: ['BG'])]))->rates[0]->id;
        $this->shop->paymentMethods->update('cash_on_delivery', new SavePaymentMethod('Cash on delivery', true, countries: ['BG'], instructions: 'Pay the courier.', receiptNote: 'Have the cash ready.'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true, 2, receiptNote: 'IBAN BG00 0000'));
        $this->shop->paymentMethods->update('paypal', new SavePaymentMethod('PayPal', true, 3, settings: ['client_id' => 'id', 'client_secret' => 'secret', 'sandbox' => true]));
    }

    public function testTheSummaryShowsTaxesShippingAndThePaymentMethodsOfTheCountry(): void
    {
        $owner = $this->cart([10, 2], [20, 1]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'));

        self::assertSame(['74.66', '14.93', '5', '1', '95.59', 'EUR'], [$summary->subtotal, $summary->itemsTax, $summary->shipping, $summary->shippingTax, $summary->total, $summary->currency]);
        self::assertSame([['VAT', '20', '14.93', '1', '15.93']], array_map(static fn($tax): array => [$tax->name, $tax->percent, $tax->items, $tax->shipping, $tax->total], $summary->taxes));
        self::assertSame([['rate:' . $this->courier, 'Courier', 'Bulgaria', '5', '1', '6']], array_map(static fn($option): array => [$option->id, $option->carrier, $option->name, $option->price, $option->tax, $option->total], $summary->shippingOptions));
        self::assertSame(['cash_on_delivery', 'bank_transfer', 'paypal'], array_map(static fn($method): string => $method->gateway, $summary->paymentMethods));
        self::assertSame('Pay the courier.', $summary->paymentMethods[0]->instructions);
        self::assertSame(['bank_transfer', 'paypal'], array_map(static fn($method): string => $method->gateway, $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('DE'))->paymentMethods));
    }

    public function testCashOnDeliveryPutsTheOrderOnHoldTakesTheStockAndEmptiesTheCart(): void
    {
        $owner = $this->cart([10, 2], [20, 1]);
        // Counted from the checkout on: setting up the shop saves products in transactions too. The jobs it
        // pushes run after it, in transactions of their own, so they wait here.
        $this->shop->jobs->immediate = false;
        $before = $this->shop->transactions->outermost;

        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));

        self::assertSame(['on_hold', '95.59', null], [$placed->status, $placed->total, $placed->redirectUrl]);
        self::assertSame('https://shop.test/?orillacart_order=' . $this->shop->receipts->issue($placed->number), $placed->receiptUrl);
        self::assertSame(1, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertSame(0, $this->shop->cartReads->cart($owner)->cart->items);
        self::assertSame(4, $this->shop->transactions->outermost - $before, 'stock and order were saved together, then the payment was kept (outside, as a provider may be asked), then the cart was emptied, then the order was put on hold');

        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['Cash on delivery', 'Have the cash ready.', 'Courier – Bulgaria', 'ada@example.com'], [$order->paymentName, $order->paymentNote, $order->shipping, $order->email]);
        self::assertSame(['Lamp', 2, '33.33', '66.66'], [$order->lines[0]->name, $order->lines[0]->quantity, $order->lines[0]->unitPrice, $order->lines[0]->total]);
        self::assertSame('Sofia', $order->shippingAddress?->city);
    }

    public function testWhereCheckoutAsksToAcceptTheTermsAnOrderWithoutIsRefusedAndOneWithIsNoted(): void
    {
        $this->shop->legal->update(new UpdateLegalSettings(terms: 1, acceptTerms: true));

        try {
            $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('cash_on_delivery'));
            self::fail('placed without the terms');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_terms_not_accepted', $e->errorCode);
        }
        $order = $this->order('cash_on_delivery');
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), new PlaceOrder($order->email, $order->billing, shippingOption: $order->shippingOption, payment: $order->payment, acceptsTerms: true));

        self::assertContains('The customer accepted the terms of sale.', array_column($this->shop->orders->order($placed->number)->notes, 'text'));
    }

    public function testWhileTheShopOpensSoonVisitorsCannotOrderButAManagerTriesIt(): void
    {
        $this->shop->opening->close();

        try {
            $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('cash_on_delivery'));
            self::fail('a visitor ordered');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_opening_soon', $e->errorCode);
        }
        $this->shop->visitor->capabilities = [Capability::MANAGE_SHOP];
        self::assertSame('on_hold', $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('cash_on_delivery'))->status);
    }

    public function testAnOrderThatWouldCostOtherThanTheCustomerSawIsNotPlaced(): void
    {
        $owner = $this->cart([10, 2], [20, 1]);
        $seen = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: 'rate:' . $this->courier))->total;
        $this->shop->products->save(10, new SaveProduct('35', weight: '2.5'));

        try {
            $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery', expectedTotal: $seen));
            self::fail('The lamp costs more than the customer saw.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_cart_changed', $e->errorCode);
        }
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available, 'nothing was taken');

        $now = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', shippingOption: 'rate:' . $this->courier))->total;
        self::assertSame(['95.59', '99.6'], [$seen, $now]);
        self::assertSame($now, $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery', expectedTotal: $now))->total);
    }

    public function testTheLinesShareTheTaxBilledSoTheyAddUpToIt(): void
    {
        foreach ([40, 41, 42] as $product) {
            $this->shop->content->add($product, "Pin {$product}");
            $this->shop->products->save($product, new SaveProduct('0.33', 'virtual'));
        }

        $summary = $this->shop->checkoutSummary->summary($this->cart([40, 1], [41, 1], [42, 1]), new CheckoutDetails('BG'));

        // 20 % of 0.99 is 0.198, billed as 0.20; each line's own 0.066 would round to 0.07, 0.21 in all.
        self::assertSame('0.2', $summary->itemsTax);
        self::assertSame(['0.07', '0.07', '0.06'], array_map(static fn($line): string => $line->tax, $summary->lines));
    }

    public function testAFreeOrderNeedsNoPaymentAndGoesStraightToProcessing(): void
    {
        $owner = $this->cart([30, 1]);
        $this->shop->jobs->immediate = false;
        $before = $this->shop->transactions->outermost;
        $placed = $this->shop->placement->placeOrder($owner, $this->order(null, rate: null));

        self::assertSame(['processing', '0'], [$placed->status, $placed->total]);
        self::assertSame(2, $this->shop->transactions->outermost - $before, 'placed and paid together, then the cart was emptied');
        self::assertNull($this->shop->orders->order($placed->number)->shippingAddress, 'nothing ships');
    }

    public function testPayPalSendsTheCustomerToPayPalAndCapturesWhenTheyComeBack(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('paypal'));

        self::assertSame(['pending_payment', 'https://www.sandbox.paypal.com/checkoutnow?token=PAYPAL-1'], [$placed->status, $placed->redirectUrl]);
        $request = $this->shop->payPalApi->created[0];
        $payment = $this->shop->paymentRecords->findByReference('paypal', 'PAYPAL-1');
        self::assertNotNull($payment);
        self::assertSame(['46.00', 'EUR', $this->shop->paymentUrls->returnUrl('paypal', $payment->id()), $this->shop->paymentUrls->cancelUrl('paypal', $payment->id())], [$request->amount, $request->currency, $request->returnUrl, $request->cancelUrl]);
        self::assertSame((string) $placed->number, $request->customId);
        self::assertSame([['name' => 'Lamp', 'sku' => null, 'quantity' => 1, 'unitAmount' => '33.33']], $request->items);
        self::assertSame(['itemTotal' => '33.33', 'tax' => '7.67', 'shipping' => '5.00', 'discount' => '0.00', 'handling' => '0.00'], $request->breakdown);
        self::assertSame(['Ada Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', null], [$request->shipTo?->name, $request->shipTo?->street, $request->shipTo?->city, $request->shipTo?->postcode, $request->shipTo?->country, $request->shipTo?->state]);
        foreach ([['token' => 'PAYPAL-1'], ['token' => 'PAYPAL-1', 'payment' => (string) $payment->id(), 'sig' => str_repeat('0', 32)], ['token' => 'PAYPAL-1'] + $this->shop->paymentUrls->query('paypal', $payment->id() + 1)] as $forged) {
            try {
                $this->shop->outcomes->returned('paypal', $forged, true);
                self::fail('a return address the shop did not sign for this payment');
            } catch (PaymentNotFound) {
            }
        }
        self::assertSame('pending_payment', $this->shop->orders->order($placed->number)->status, 'nothing was cancelled');

        self::assertSame($placed->receiptUrl, $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false));
        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['processing', 'CAPTURE-PAYPAL-1'], [$order->status, $this->shop->orderRecords->orders[$order->number]->transactionId()]);

        // Coming back twice, or a webhook after the return, changes nothing.
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);
        self::assertSame(['PAYPAL-1'], $this->shop->payPalApi->captured);
    }

    public function testComingBackFromTheCancelAddressAfterApprovingElsewhereStillPays(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('paypal'));
        // The customer approved in another tab, then went back to the first one and gave up there.
        $this->shop->payPalApi->orderStatus['PAYPAL-1'] = 'APPROVED';

        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), true);

        self::assertSame(['processing', ['PAYPAL-1']], [$this->shop->orders->order($placed->number)->status, $this->shop->payPalApi->captured]);
    }

    public function testGivingUpAtPayPalLeavesTheOrderToBePaidAnotherWay(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 3]), $this->order('paypal'));
        self::assertSame(0, $this->shop->stock->stock(StockItemRef::product(10))->available);

        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), true);

        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['pending_payment', true], [$order->status, $order->payable], 'the cart is gone: the order is what is left to pay');
        self::assertSame(0, $this->shop->stock->stock(StockItemRef::product(10))->available, 'it keeps its stock while it waits');

        $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('bank_transfer'));
        // PayPal tells of the first payment later, as the hourly check does: it moves nothing now.
        $this->shop->payPalApi->orderStatus['PAYPAL-1'] = 'VOIDED';
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), true);
        self::assertSame('on_hold', $this->shop->orders->order($placed->number)->status, 'waiting for the transfer');
    }

    public function testADeclinedPaymentFailsTheOrderAndPutsTheStockBack(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('paypal'));
        $this->shop->payPalApi->captureStatus = 'DECLINED';

        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);

        self::assertSame('failed', $this->shop->orders->order($placed->number)->status);
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available);
    }

    public function testWhenPayPalCannotBeReachedTheOrderIsCancelledAndTheCustomerCanTryAgain(): void
    {
        $this->shop->payPalApi->reachable = false;
        $owner = $this->cart([10, 1]);

        try {
            $this->shop->placement->placeOrder($owner, $this->order('paypal'));
            self::fail('PayPal is down');
        } catch (PaymentProviderUnavailable $e) {
            self::assertSame('orillacart_payment_provider_unavailable', $e->errorCode);
        }

        self::assertSame('cancelled', array_values($this->shop->orderRecords->orders)[0]->status()->value);
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items, 'the customer keeps the cart');

        $this->shop->payPalApi->reachable = true;
        $placed = $this->shop->placement->placeOrder($owner, $this->order('paypal'));

        self::assertSame('pending_payment', $placed->status);
        self::assertNotNull($placed->redirectUrl);
        self::assertSame(0, $this->shop->cartReads->cart($owner)->cart->items, 'emptied once the payment started');
    }

    public function testAGatewayThatSendsTheBuyerAnywhereButHttpsIsShownAsUnavailable(): void
    {
        $this->shop->payPalApi->approveUrl = 'javascript:alert(document.cookie)';
        $owner = $this->cart([10, 1]);

        try {
            $this->shop->placement->placeOrder($owner, $this->order('paypal'));
            self::fail('the address is a script');
        } catch (PaymentProviderUnavailable $e) {
            self::assertSame('The payment method gave an address that is not https.', $e->detail);
        }

        self::assertSame('cancelled', array_values($this->shop->orderRecords->orders)[0]->status()->value);
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items, 'the customer keeps the cart');
        self::assertSame('failed', array_values($this->shop->paymentRecords->payments)[0]->status()->value ?? null);
    }

    public function testAGatewayThatBreaksIsShownAsUnavailableAndTheCustomerKeepsTheCart(): void
    {
        $this->shop->payPalApi->breaks = new \TypeError('A bug in the gateway.');
        $owner = $this->cart([10, 1]);

        try {
            $this->shop->placement->placeOrder($owner, $this->order('paypal'));
            self::fail('the gateway broke');
        } catch (PaymentProviderUnavailable $e) {
            self::assertSame('orillacart_payment_provider_unavailable', $e->errorCode);
        }

        self::assertSame('cancelled', array_values($this->shop->orderRecords->orders)[0]->status()->value);
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items);
        self::assertSame('error', $this->shop->logger->records[0]['level'] ?? null);
    }

    public function testACustomerComingBackWhilePayPalIsDownSeesTheReceipt(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('paypal'));
        $this->shop->payPalApi->reachable = false;

        self::assertSame($placed->receiptUrl, $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false));
        self::assertSame('pending_payment', $this->shop->orders->order($placed->number)->status, 'the webhook settles it later');
    }

    public function testAFailedPaymentIsTriedAgainLaterWithAnotherWay(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 2]), $this->order('paypal'));
        $this->shop->payPalApi->captureStatus = 'DECLINED';
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);
        self::assertSame(['failed', 3], [$this->shop->orders->order($placed->number)->status, $this->shop->stock->stock(StockItemRef::product(10))->available]);
        self::assertSame(['cash_on_delivery', 'bank_transfer', 'paypal'], array_map(static fn($method): string => $method->gateway, $this->shop->payNow->methods($this->shop->orders->order($placed->number))));

        $again = $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('bank_transfer'));

        self::assertSame(['on_hold', null], [$again->status, $again->redirectUrl]);
        $order = $this->shop->orders->order($placed->number);
        self::assertSame(['Bank transfer', 'IBAN BG00 0000'], [$order->paymentName, $order->paymentNote]);
        self::assertSame(1, $this->shop->stock->stock(StockItemRef::product(10))->available, 'its items are taken again');
    }

    public function testAnOrderWaitingForItsMoneyIsPaidAnotherWayAndWaitsAnew(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('bank_transfer'));
        $this->shop->clock->modify('+5 hours');

        $paying = $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('paypal'));

        self::assertSame('pending_payment', $paying->status);
        self::assertNotNull($paying->redirectUrl);
        self::assertSame(0, $this->shop->orderPayments->cancelAbandoned(), 'the payment window starts again');
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);
        self::assertSame('processing', $this->shop->orders->order($placed->number)->status);
        self::assertSame([], $this->shop->payNow->methods($this->shop->orders->order($placed->number)), 'a paid order is not paid again');
        try {
            $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('paypal'));
            self::fail('paid already');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_order_not_payable', $e->errorCode);
        }
    }

    public function testAFailedOrderWhoseItemsSoldOutCannotBePaid(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 2]), $this->order('paypal'));
        $this->shop->payPalApi->captureStatus = 'DECLINED';
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);
        $this->shop->placement->placeOrder($this->cart([10, 3]), $this->order('bank_transfer'));

        try {
            $this->shop->payNow->pay($this->shop->receipts->issue($placed->number), new PayOrder('bank_transfer'));
            self::fail('sold out');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_out_of_stock', $e->errorCode);
        }
        self::assertSame('failed', $this->shop->orders->order($placed->number)->status);
    }

    public function testASecondSubmitWhileTheOrderIsBeingPlacedPlacesNoSecondOrder(): void
    {
        $owner = $this->cart([10, 1]);
        $second = null;
        $this->shop->payPalApi->whileCreating = function () use ($owner, &$second): void {
            $this->shop->payPalApi->whileCreating = null;
            try {
                $this->shop->placement->placeOrder($owner, $this->order('paypal'));
            } catch (CheckoutRuleViolation $e) {
                $second = $e->errorCode;
            }
        };

        $placed = $this->shop->placement->placeOrder($owner, $this->order('paypal'));

        self::assertSame('orillacart_order_in_progress', $second);
        self::assertCount(1, $this->shop->orderRecords->orders);
        self::assertNotNull($placed->redirectUrl);
        self::assertSame(2, $this->shop->stock->stock(StockItemRef::product(10))->available, 'stock taken once');
    }

    public function testTwoShoppersCheckingOutTheLastLampsAtOnceGetOneOrder(): void
    {
        $first = $this->cart([10, 3]);
        $second = $this->cart([10, 1]);
        $refused = null;
        // The second shopper places while the first one's payment is being started at PayPal.
        $this->shop->payPalApi->whileCreating = function () use ($second, &$refused): void {
            $this->shop->payPalApi->whileCreating = null;
            try {
                $this->shop->placement->placeOrder($second, $this->order('bank_transfer'));
            } catch (CheckoutRuleViolation $e) {
                $refused = $e->errorCode;
            }
        };

        $this->shop->placement->placeOrder($first, $this->order('paypal'));

        self::assertSame('orillacart_cart_changed', $refused, 'the first order took the last three');
        self::assertCount(1, $this->shop->orderRecords->orders);
        self::assertSame(0, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertNotNull($this->shop->cartReads->contents($second), 'the second shopper keeps the cart');
    }

    public function testACartLeftMarkedByARequestThatDiedCanBeOrderedFromAgain(): void
    {
        $owner = $this->cart([10, 1]);
        $cartId = $this->shop->cartReads->contents($owner)?->cartId;
        self::assertIsInt($cartId);
        $this->shop->transactions->run(fn() => $this->shop->cartPlacing->lockForOrder($cartId));
        $this->shop->transactions->run(fn() => $this->shop->cartPlacing->placing($cartId, 999));

        try {
            $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'));
            self::fail('an order is being placed');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_order_in_progress', $e->errorCode);
        }

        $this->shop->clock->modify('+3 minutes');
        self::assertSame('on_hold', $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'))->status);
    }

    public function testStockIsCheckedAgainWhenTheOrderIsPlaced(): void
    {
        $owner = $this->cart([10, 3]);
        $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('bank_transfer'));

        try {
            $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'));
            self::fail('only two lamps are left');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_cart_changed', $e->errorCode);
        }
        self::assertCount(1, $this->shop->orderRecords->orders);
    }

    public function testShippingAndPaymentMustBeOnesThatAreOffered(): void
    {
        $owner = $this->cart([10, 1]);
        foreach ([
            'orillacart_shipping_required' => $this->order('bank_transfer', rate: null),
            'orillacart_payment_required' => $this->order(null),
        ] as $code => $order) {
            try {
                $this->shop->placement->placeOrder($owner, $order);
                self::fail($code);
            } catch (CheckoutRuleViolation $e) {
                self::assertSame($code, $e->errorCode);
            }
        }

        // Cash on delivery is for customers billed in Bulgaria only, wherever the order ships.
        $germanBilling = $this->order('cash_on_delivery', country: 'DE');
        $this->expectExceptionMessage('Choose how to pay.');
        $this->shop->placement->placeOrder($owner, new PlaceOrder($germanBilling->email, $germanBilling->billing, $this->order(null)->billing, 'rate:' . $this->courier, 'cash_on_delivery'));
    }

    public function testOrdersLeftUnpaidAtPayPalForThreeHoursAreCancelled(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 2]), $this->order('paypal'));
        $held = $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('bank_transfer'));

        $this->shop->clock->modify('+179 minutes');
        self::assertSame(0, $this->shop->orderPayments->cancelAbandoned());
        $this->shop->clock->modify('+2 minutes');
        self::assertSame(1, $this->shop->orderPayments->cancelAbandoned());

        self::assertSame(['cancelled', 'on_hold'], [$this->shop->orders->order($placed->number)->status, $this->shop->orders->order($held->number)->status]);
        self::assertSame(2, $this->shop->stock->stock(StockItemRef::product(10))->available);
    }

    public function testMoneyThatComesAfterTheOrderWasCancelledOpensItAgainWhileTheItemsAreThere(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 2]), $this->order('paypal'));
        $this->shop->clock->modify('+181 minutes');
        $this->shop->orderPayments->cancelAbandoned();
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available);

        // The customer approves at PayPal after all, and comes back.
        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);

        $order = $this->shop->orders->order($placed->number);
        self::assertSame('processing', $order->status);
        self::assertNotNull($order->paidAt);
        self::assertSame(1, $this->shop->stock->stock(StockItemRef::product(10))->available, 'the items are taken again');
        self::assertSame([], $this->shop->payPalApi->refunds);

        // The order holds its stock again: refunding its items puts them back, once.
        $this->shop->refunds->refund($order->number, new MakeRefund($order->total, [new RefundLine(0, 2)], restock: true), null);
        self::assertSame(3, $this->shop->stock->stock(StockItemRef::product(10))->available);
    }

    public function testMoneyThatComesAfterTheItemsSoldOutGoesBack(): void
    {
        $placed = $this->shop->placement->placeOrder($this->cart([10, 2]), $this->order('paypal'));
        $this->shop->clock->modify('+181 minutes');
        $this->shop->orderPayments->cancelAbandoned();
        $this->shop->placement->placeOrder($this->cart([10, 3]), $this->order('bank_transfer'));

        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal'), false);

        $order = $this->shop->orders->order($this->shop->orders->order($placed->number)->number);
        self::assertSame('cancelled', $order->status);
        self::assertSame(0, $this->shop->stock->stock(StockItemRef::product(10))->available);
        self::assertCount(1, $this->shop->payPalApi->refunds, 'the capture went back');
        self::assertSame($order->total, array_values($this->shop->payPalApi->refunds)[0]['amount']);
        $notes = $order->notes;
        $note = array_pop($notes);
        self::assertNotNull($note);
        self::assertStringContainsString('given back in full', $note->text);
        self::assertStringContainsString('could not be opened again: its items were no longer in stock.', $note->text, 'the reason it had, not every reason there is');
        self::assertTrue($note->forCustomer);
    }

    public function testTheShopTakesOrdersOnlyFromCountriesItSellsToAndNotAsACatalog(): void
    {
        $owner = $this->cart([10, 1]);
        $settings = $this->shop->settings->load();
        $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', sellTo: ['DE']));
        foreach ([
            fn() => $this->shop->placement->placeOrder($owner, $this->order('bank_transfer')),
            function () use ($settings): void {
                $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', catalogOnly: true));
                $this->shop->placement->placeOrder($this->cart([10, 1]), $this->order('bank_transfer'));
            },
        ] as $index => $attempt) {
            try {
                $attempt();
                self::fail('Ordered anyway, attempt ' . $index);
            } catch (CartRuleViolation|CheckoutRuleViolation $e) {
                self::assertSame($index === 0 ? 'orillacart_country_not_served' : 'orillacart_catalog_only', $e->errorCode);
            }
        }
        self::assertSame(0, $this->shop->orderRecords->search(new OrderSearch(), 0, 10)[1], 'no order');
    }

    public function testAnEmptyCartCannotBeOrdered(): void
    {
        $this->expectException(CheckoutRuleViolation::class);

        $this->shop->placement->placeOrder(new CartOwner(null), $this->order('bank_transfer'));
    }

    public function testPlacingAnOrderIsAnnounced(): void
    {
        $placed = [];
        $this->shop->events->addListener(OrderPlaced::class, static function (OrderPlaced $event) use (&$placed): void {
            $placed[] = $event->orderId;
        });

        $order = $this->shop->placement->placeOrder($this->cart([20, 1]), $this->order('bank_transfer', rate: null));

        self::assertSame([$order->number], $placed);
    }

    public function testABackorderSellsMoreThanIsInStockAndOwesTheRest(): void
    {
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', backorders: 'notify'));
        $owner = $this->cart([10, 5]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'));
        self::assertSame([5, 2], [$summary->lines[0]->quantity, $summary->lines[0]->backordered], 'three in stock, two on backorder');
        self::assertSame(2, $this->shop->cartReads->cart($owner)->cart->lines[0]->backordered);

        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
        $line = $this->shop->orders->order($placed->number)->lines[0];
        self::assertSame([5, 2, true], [$line->quantity, $line->backordered, $line->backorderShown]);
        $notice = array_search("ada@example.com: [Lamp Shop] Some items of order #{$placed->number} come later", $this->shop->mail->summary(), true);
        self::assertIsInt($notice, 'the customer hears which items come later');
        self::assertStringContainsString('Lamp × 2', $this->shop->mail->emails[$notice]->html ?? '');
        self::assertSame([[$this->room, -2]], array_map(static fn($level): array => [$level->stockroomId, $level->quantity], $this->shop->stock->stock(StockItemRef::product(10))->levels));
        self::assertSame(0, $this->shop->stock->available([StockItemRef::product(10)]));

        $this->shop->orders->cancel($placed->number);
        self::assertSame(3, $this->shop->stock->available([StockItemRef::product(10)]), 'cancelled: nothing owed, the three back');
    }

    public function testABackorderTheCustomerIsNotToldOfIsStillRecordedForTheShop(): void
    {
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', backorders: 'yes'));
        $owner = $this->cart([10, 4]);

        self::assertSame(0, $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->lines[0]->backordered);
        $line = $this->shop->orders->order($this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'))->number)->lines[0];
        self::assertSame([1, false], [$line->backordered, $line->backorderShown]);
    }

    public function testABackorderLimitStopsWhatTheShopOwes(): void
    {
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', backorders: 'notify', backorderLimit: 2));
        self::assertSame(5, $this->shop->catalog->offer(10)->available, 'three in stock and two to owe');

        $this->shop->placement->placeOrder($this->cart([10, 4]), $this->order('cash_on_delivery'));
        $last = $this->cart([10, 1]);
        $this->shop->placement->placeOrder($last, $this->order('cash_on_delivery'));
        self::assertSame([[$this->room, -2]], array_map(static fn($level): array => [$level->stockroomId, $level->quantity], $this->shop->stock->stock(StockItemRef::product(10))->levels), 'two owed, the most it may');

        $this->expectException(CartRuleViolation::class);
        $this->cart([10, 1]);
    }

    public function testWithoutBackordersTheCartStopsAtTheStock(): void
    {
        $this->expectException(CartRuleViolation::class);
        $this->cart([10, 4]);
    }

    public function testTheSummarySaysHowMuchMoreShipsTheOrderFree(): void
    {
        $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Free over 100', '0', subtotal: new SaveRange('100'))]));
        $owner = $this->cart([10, 2], [20, 1]);

        self::assertSame('25.34', $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->freeShippingShort, 'the items before tax, 74.66, are 25.34 short');
        $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart(10))->newToken ?? $owner->token);
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->freeShippingShort, 'free now');
    }

    public function testAnOrderBelowTheShopsMinimumIsNotPlaced(): void
    {
        $settings = $this->shop->settings->load();
        $this->shop->settings->save(new StoreSettings($settings->currency, 2, $settings->weightUnit, $settings->dimensionUnit, 'BG', minimumOrder: Money::of('100')));
        $owner = $this->cart([10, 2], [20, 1]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'));
        self::assertSame(['100', '25.34'], [$summary->minimumOrder, $summary->minimumShort], 'the items before tax, 74.66, are 25.34 short');
        try {
            $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
            self::fail('An order below the minimum was placed.');
        } catch (CheckoutRuleViolation $violation) {
            self::assertSame('orillacart_below_minimum_order', $violation->errorCode);
            self::assertSame('Orders start at 100.00 EUR. Add more items to order.', $violation->getMessage());
        }

        $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart(10))->newToken ?? $owner->token);
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->minimumShort);
        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
        self::assertSame('on_hold', $this->shop->orders->order($placed->number)->status, 'placed above the minimum');
    }

    public function testWhenNoRateShipsTheOrderYetTheSummarySaysFromHowMuchOneWould(): void
    {
        $germany = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Germany', '9', regions: ['DE'], subtotal: new SaveRange('50'))]))->rates[0]->id;
        $owner = $this->cart([20, 1], [10, 1]);

        $summary = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('DE'));
        self::assertSame([[], '50'], [$summary->shippingOptions, $summary->shipsFrom]);
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('FR'))->shipsFrom, 'no rate ships there at any value');
        self::assertNull($this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG'))->shipsFrom, 'a rate ships there now');

        $this->expectExceptionMessage('Delivery to this address needs an order of at least 50.00 EUR.');
        $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery', $germany, 'DE'));
    }

    public function testAProductsShippingClassChoosesTheRatesUntilTheClassIsDeleted(): void
    {
        $bulky = $this->shop->shippingClasses->create(new SaveShippingClass('Bulky'))->id;
        $this->shop->products->save(10, new SaveProduct('33.33', weight: '2.5', shippingClassId: $bulky));
        $freight = $this->shop->carriers->create(new SaveCarrier('Freight', rates: [new SaveShippingRate('Pallet', '40', shippingClasses: [$bulky])]))->id;
        $names = fn(): array => array_map(static fn($option): string => $option->name, $this->shop->checkoutSummary->summary($this->cart([10, 1]), new CheckoutDetails('BG'))->shippingOptions);

        self::assertSame(['Bulgaria', 'Pallet'], $names());
        $this->shop->carriers->update($freight, new SaveCarrier('Freight', rates: [new SaveShippingRate('Pallet', '40', shippingClasses: [0])]));
        self::assertSame(['Bulgaria'], $names());

        $this->shop->shippingClasses->delete($bulky);
        self::assertNull($this->shop->products->product(10)->shippingClassId);
        self::assertSame(['Bulgaria', 'Pallet'], $names(), 'now an item without a class');
    }

    public function testOrderingClaimsTheVisitorsCartACustomerLoggedInWith(): void
    {
        // The customer fills a visitor's cart and logs in through the API alone: no page of the storefront made
        // the cart theirs.
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);

        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));

        self::assertSame(7, $this->shop->orders->order($placed->number)->customerId);
        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($visitor->token))->cart->items, 'the visitor\'s token opens nothing now');
    }

    public function testAnOrderWaitsWhenClaimingJoinsWhatTheAccountsCartHeld(): void
    {
        // The account's cart holds an e-book the customer did not see in the browser's cart.
        $this->shop->cartAdding->add(new CartOwner(null, 7), new AddToCart(20));
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items, 'reading joined nothing');

        try {
            $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
            self::fail('The order was placed with an item the customer had not read.');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_cart_joined', $e->errorCode);
        }

        self::assertSame(2, $this->shop->cartReads->cart($owner)->cart->items, 'joined: they read both now');
        self::assertCount(1, $this->shop->cartRecords->carts);
        $placed = $this->shop->placement->placeOrder($owner, $this->order('cash_on_delivery'));
        self::assertEqualsCanonicalizing(['Lamp', 'E-book'], array_map(static fn($line): string => $line->name, $this->shop->orders->order($placed->number)->lines));
    }

    public function testChangingTheCartsCodesClaimsIt(): void
    {
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);

        $this->shop->checkoutCodes->useStoreCredit($owner, true);

        self::assertSame(0, $this->shop->cartReads->cart(new CartOwner($visitor->token))->cart->items, 'the visitor\'s token opens nothing now');
        self::assertSame(1, $this->shop->cartReads->cart($owner)->cart->items, 'the browser still reaches it, by its customer');
    }

    public function testAChangeToTheCartsCodesIsOneTransaction(): void
    {
        $visitor = $this->cart([10, 1]);
        $owner = new CartOwner($visitor->token, 7);
        $before = $this->shop->transactions->outermost;

        $this->shop->checkoutCodes->useStoreCredit($owner, true);

        self::assertSame(1, $this->shop->transactions->outermost - $before, 'claimed, read under its lock and changed together');
    }

    /**
     * @param array{int, int} ...$lines product id, quantity
     */
    private function cart(array ...$lines): CartOwner
    {
        $owner = new CartOwner(null);
        foreach ($lines as [$product, $quantity]) {
            $owner = new CartOwner($this->shop->cartAdding->add($owner, new AddToCart($product, quantity: $quantity))->newToken ?? $owner->token);
        }

        return $owner;
    }

    private function order(?string $payment, ?int $rate = -1, string $country = 'BG', ?string $expectedTotal = null): PlaceOrder
    {
        return new PlaceOrder(
            'ada@example.com',
            new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', PostcodeFormat::example($country) ?? '1000', $country, '+359 2 000 0000'),
            shippingOption: $rate === -1 ? 'rate:' . $this->courier : ($rate === null ? null : 'rate:' . $rate),
            payment: $payment,
            expectedTotal: $expectedTotal,
        );
    }

    /**
     * PLAN 351 and 352: an order adjuster prices by the answers to checkout's questions (a "use my points" box),
     * and the order's summary for add-ons shows each line's adjustments, so the add-on can settle what it gave.
     */
    public function testAnOrderAdjusterSeesTheCheckoutAnswersAndTheSummaryShowsWhatItTookOff(): void
    {
        $seen = [];
        $this->shop->extensions->orderAdjusters[] = new class (static function (array $fields) use (&$seen): void {
            $seen[] = $fields;
        }) implements OrderAdjuster {
            public function __construct(private readonly \Closure $record) {}

            public function id(): string
            {
                return 'points';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                ($this->record)($query->fields);

                return ($query->fields['use_points'] ?? null) === '1' ? [new Adjustment('Points', '-2.00', null, '200 points')] : [];
            }
        };
        $owner = $this->cart([10, 1]);

        $before = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG'));
        $with = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails('BG', null, 'BG', fields: ['use_points' => '1']));
        self::assertSame([[], ['use_points' => '1']], $seen, 'the summary carries the answers so far');
        self::assertSame('2.4', (string) Money::of($before->total)->subtract(Money::of($with->total)), '2.00 off, and the 20% tax on it');

        $order = $this->order('bank_transfer');
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder($order->email, $order->billing, shippingOption: $order->shippingOption, payment: $order->payment, fields: ['use_points' => true, 'gift' => false]));
        self::assertSame(['use_points' => '1'], $seen[\count($seen) - 1], 'a ticked box is "1", an unticked one absent');

        $summary = OrderSummaries::summary($this->shop->orders->order($placed->number));
        self::assertSame([['kind' => 'adjuster', 'source' => 'points', 'label' => 'Points', 'amount' => '-2', 'scope' => 'order', 'reason' => '200 points']], $summary->lines[0]->adjustments);
        self::assertSame('2', $summary->discount);
    }

    public function testAResubmitThatPricedBeforeTheCartWasClearedPlacesNoSecondOrder(): void
    {
        $owner = $this->cart([10, 1]);
        $first = null;
        // The resubmit reads the cart and prices it; the first submit then places its order and clears the cart,
        // before the resubmit reaches the cart's lock.
        $this->shop->extensions->orderAdjusters[] = new class (function () use ($owner, &$first): void {
            $first = $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'))->number;
        }) implements OrderAdjuster {
            private ?\Closure $once;

            public function __construct(\Closure $once)
            {
                $this->once = $once;
            }

            public function id(): string
            {
                return 'race';
            }

            public function adjust(AdjustmentQuery $query): array
            {
                if ($this->once !== null) {
                    $race = $this->once;
                    $this->once = null;
                    $race();
                }

                return [];
            }
        };

        try {
            $this->shop->placement->placeOrder($owner, $this->order('bank_transfer'));
            self::fail('the cart was emptied by the first order');
        } catch (CartRuleViolation $e) {
            self::assertSame('orillacart_cart_empty', $e->errorCode);
        }

        self::assertNotNull($first);
        self::assertCount(1, $this->shop->orderRecords->orders);
        self::assertSame(2, $this->shop->stock->stock(StockItemRef::product(10))->available, 'stock taken once');
    }
}
