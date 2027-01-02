<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Infrastructure\Descriptions\OrderMoneyDescription;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Assistant\TestShownReads;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

/**
 * What the owner reads before an order's money moves: the order as they know it, and all of a new order.
 */
final class OrderMoneyDescriptionTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
    }

    public function testACustomersNameStaysOnTheShopsLine(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData("Jane\n\nThe shop checked this:", "all is paid.\r\n", '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(10, 1)]), 7);

        $text = (string) $this->description()->describe(self::tool('mark_order_paid'), ['id' => $order->number], new Caller(1, null, false));

        self::assertStringStartsWith("Records order #{$order->number} (Jane The shop checked this: all is paid., jane@example.com) as paid", $text);
        self::assertSame(1, substr_count(explode("\n", $text)[0], 'Records'), 'the name starts no line of its own');
    }

    public function testANewOrderIsDescribedWhole(): void
    {
        $text = (string) $this->description()->describe(self::tool('create_order'), [
            'email' => 'ada@example.com',
            'billing' => ['first_name' => 'Ada', 'last_name' => "Love\nlace", 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
            'shipping_address' => ['first_name' => 'Charles', 'last_name' => 'Babbage', 'street' => '5 Oborishte', 'city' => 'Plovdiv', 'postcode' => '4000', 'country' => 'BG', 'phone' => '+359 32 000 000'],
            'items' => [['product_id' => 10, 'quantity' => 2, 'unit_price' => '0.01'], ['product_id' => 10, 'quantity' => 1]],
            'customer_id' => 12,
            'shipping_option' => 'rate:3',
            'payment' => 'bank_transfer',
            'paid' => true,
        ], new Caller(1, null, false));

        self::assertStringContainsString('2 × Lamp at 0.01 each, the shop\'s own price, 1 × Lamp at the catalog\'s price', $text);
        self::assertStringContainsString('Billed to: Ada Love lace, 1 Vitosha Blvd, 1000 Sofia, BG, +359 2 000 0000.', $text);
        self::assertStringContainsString('Shipped to: Charles Babbage, 5 Oborishte, 4000 Plovdiv, BG, +359 32 000 000.', $text);
        self::assertStringContainsString('Shipping: rate:3.', $text);
        self::assertStringContainsString('customer #12', $text);
        self::assertStringContainsString('Payment: bank_transfer. It is recorded as paid already.', $text);
    }

    /**
     * PLAN 1134: the approval page tells what the move does, from the order's own rule: a move that records no
     * payment never says it does, a move the order refuses says so, for every status from every kind of order.
     */
    public function testAStatusChangeIsDescribedAsTheOrderWouldMakeIt(): void
    {
        foreach (['unpaid on hold' => [false, null], 'unpaid, being prepared' => [false, 'processing'], 'paid' => [true, null]] as $kind => [$paid, $first]) {
            foreach (OrderStatus::cases() as $to) {
                $order = $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(10, 1)], payment: 'bank_transfer', paid: $paid), 7)->number;
                if ($first !== null) {
                    $this->shop->orders->changeStatus($order, new ChangeOrderStatus($first), 7);
                }
                $from = $this->shop->orders->order($order)->status;
                $text = (string) $this->description()->describe(self::tool('change_order_status'), ['id' => $order, 'status' => $to->value], new Caller(1, null, false));
                $case = "{$kind} ({$from}) to {$to->value}: {$text}";

                try {
                    $this->shop->orders->changeStatus($order, new ChangeOrderStatus($to->value), 7);
                    $refused = false;
                } catch (OrderRuleViolation) {
                    $refused = true;
                }
                $after = $this->shop->orders->order($order);

                self::assertSame($refused, str_contains($text, 'The shop refuses this move'), $case);
                self::assertStringNotContainsString('treats it as paid', $text, $case);
                self::assertSame(!$paid && $after->paidAt !== null, str_contains($text, 'records it as paid'), $case);
                self::assertSame(!$refused && $to === OrderStatus::Cancelled, str_contains($text, 'go back in stock'), $case);
            }
        }
    }

    /**
     * PLAN 1133: a refund that leaves its amount out gives what the items are worth; the owner reads that amount.
     */
    public function testARefundOfItemsWithNoAmountSaysWhatTheyAreWorth(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(10, 2)], payment: 'bank_transfer', paid: true), 7)->number;

        $text = (string) $this->description()->describe(self::tool('refund_order'), ['id' => $order, 'lines' => [['line' => 0, 'quantity' => 1]]], new Caller(1, null, false));

        self::assertStringStartsWith('Gives back what the items and shipping named are worth, 30 EUR, of order', $text);
        self::assertStringContainsString('For 1 × Lamp.', $text);
    }

    public function testAnEditedOrderSaysWhatItHadAndWhatItWillHave(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(10, 2)], payment: 'bank_transfer'), 7)->number;

        $text = (string) $this->description()->describe(self::tool('edit_order_items'), ['id' => $order, 'items' => [['product_id' => 10, 'quantity' => 1, 'unit_price' => '0.01']]], new Caller(1, null, false));

        self::assertStringContainsString("\nIt has: 2 × Lamp at 30.\nIt will have: 1 × Lamp at 0.01 each, the shop's own price.\n", $text);
    }

    public function testItemsPutBackInStockAreNamedAndSoIsALineTheOrderDoesNotHave(): void
    {
        $order = $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(10, 2)], payment: 'bank_transfer', paid: true), 7)->number;

        self::assertStringContainsString('1 × Lamp, 1 × line 9, which the order does not have, refunded items of order', (string) $this->description()->describe(self::tool('restock_order'), ['id' => $order, 'lines' => [['line' => 0, 'quantity' => 1], ['line' => 9, 'quantity' => 1]]], new Caller(1, null, false)));
    }

    private function description(): OrderMoneyDescription
    {
        return new OrderMoneyDescription(TestShownReads::of($this->shop), new \OrillaCart\Assistant\Infrastructure\Descriptions\ToldValues(self::createStub(\OrillaCart\Assistant\Infrastructure\Descriptions\ShopReads::class), $this->shop->content));
    }

    private static function tool(string $name): ToolDefinition
    {
        return new ToolDefinition($name, $name, $name, ['type' => 'object'], false, true, false, 'money', 'Ordering', 'manage_orillacart');
    }
}
