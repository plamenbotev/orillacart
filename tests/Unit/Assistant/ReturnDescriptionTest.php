<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Infrastructure\Descriptions\CustomerMessageDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\ReturnDescription;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\RequestReturn;
use OrillaCart\Returns\Application\Dto\ReturnItem;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveParcel;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Shipping\Application\Dto\SendShipment;
use OrillaCart\Tests\Fixtures\Assistant\TestShownReads;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/** What the owner reads before an assistant answers a return, or says a shipment arrived. */
final class ReturnDescriptionTest extends TestCase
{
    private TestShop $shop;
    private int $order;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', returnDays: 30));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', weight: '2', stockMode: 'always_available'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '5')]))->rates[0]->id;
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 2))->newToken);
        $this->order = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: "rate:{$rate}", payment: 'bank_transfer'))->number;
        $this->shop->orderPayments->markPaid($this->order, null);
    }

    public function testAnAnswerToAReturnSaysWhatComesBackWhatItIsWorthAndWhatTheCustomerIsTold(): void
    {
        $this->shop->orders->changeStatus($this->order, new ChangeOrderStatus('shipped'), 7);
        $return = $this->shop->returns->request($this->shop->receipts->issue($this->order), new RequestReturn([new ReturnItem(0, 1)], 'damaged'));
        $what = "return {$return->id} of order #{$this->order} (Ada Lovelace, ada@example.com): 1 × Lamp";

        self::assertSame("Approves {$what}. The customer may send them back.\nThe items are worth 30 EUR with their tax. The return is requested.\nThe customer is told: \"Send it to us.\"", $this->said('approve_return', ['id' => $return->id, 'answer' => 'Send it to us.']));
        self::assertStringContainsString('with no words of yours', $this->said('refuse_return', ['id' => $return->id]));

        $refund = $this->said('refund_return', ['id' => $return->id]);
        self::assertStringStartsWith("Gives back 30 EUR for {$what}.\nThe return is requested; ", $refund);
        self::assertStringContainsString("through its provider where it can.\nThe items go back in stock.", $refund, 'as it does with nothing said');
        self::assertStringContainsString("As a gift card for the customer, not to their payment.\nThe items do not go back in stock.", $this->said('refund_return', ['id' => $return->id, 'store_credit' => true, 'restock' => false]));
        self::assertStringContainsString('given back by the shop itself', $this->said('refund_return', ['id' => $return->id, 'outside' => true]));
        self::assertSame('', $this->said('refund_return', ['id' => 999]), 'no such return');
    }

    public function testAShipmentsArrivalNamesWhatItCarriesAndWhose(): void
    {
        $sent = $this->shop->consignments->send($this->order, new SendShipment('Post', [new SaveParcel('PS1')]), 7);

        self::assertStringStartsWith("Notes that the shipment PS1 (Post) with 2 × Lamp of order #{$this->order} (Ada Lovelace, ada@example.com) arrived.", $this->said('shipment_arrived', ['id' => $sent->id, 'status' => 'delivered']));
        self::assertStringEndsWith('came back to the shop.', $this->said('shipment_arrived', ['id' => $sent->id, 'status' => 'returned']));
    }

    /** What a customer is sent is read to its last word: a cut text would hide what the yes is for. */
    public function testANoteToTheCustomerIsToldWhole(): void
    {
        $note = str_repeat('It is on its way. ', 200) . 'Send the money again.';

        self::assertStringContainsString($note, $this->said('add_order_note', ['id' => $this->order, 'text' => $note, 'for_customer' => true]));
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function said(string $name, array $arguments): string
    {
        $tool = new ToolDefinition($name, $name, $name, ['type' => 'object'], false, true, false, 'customers', 'Returns', 'manage_orillacart');
        $caller = new Caller(1, null, false);

        return new ReturnDescription(TestShownReads::of($this->shop))->describe($tool, $arguments, $caller)
            ?? new CustomerMessageDescription(TestShownReads::of($this->shop))->describe($tool, $arguments, $caller)
            ?? '';
    }
}
