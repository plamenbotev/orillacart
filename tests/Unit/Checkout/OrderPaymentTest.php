<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Checkout\Application\Dto\PayOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Domain\PaymentNotFound;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Tests\Fixtures\Checkout\LampShopCheckout;
use PHPUnit\Framework\TestCase;

/**
 * Paying an order once it is placed: at PayPal and back, a failed or late payment, another way to pay.
 */
final class OrderPaymentTest extends TestCase
{
    use LampShopCheckout;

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

        $this->shop->outcomes->returned('paypal', $this->shop->returnQuery('PAYPAL-1', 'paypal', approved: false), true);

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
}
