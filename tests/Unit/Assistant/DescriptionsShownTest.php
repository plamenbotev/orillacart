<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\AssistantTools;
use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallDescriptions;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\NotShownToCaller;
use OrillaCart\Assistant\Application\ToolSources;
use OrillaCart\Assistant\Infrastructure\Descriptions\BalanceDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\CustomerMessageDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\ImportDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\OrderMoneyDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\ReturnDescription;
use OrillaCart\Assistant\Infrastructure\Descriptions\ShopReads;
use OrillaCart\Assistant\Infrastructure\Descriptions\ShownReads;
use OrillaCart\Assistant\Infrastructure\Descriptions\ToldValues;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\RefundWorthQuery;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Assistant\TestShownReads;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use PHPUnit\Framework\TestCase;

/**
 * What a call's description tells is held to the rights its views name (#[Shows]), as the call's answer is: the
 * words go to the owner who is asked and back to the caller, and a tool under one right is not told the records of
 * another. The caller is then asked about the tool and what it sent.
 */
final class DescriptionsShownTest extends TestCase
{
    private TestShop $shop;
    private int $order;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->order = $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(10, 1)], payment: 'bank_transfer', paid: true), 7)->number;
    }

    public function testACallerWhoMayNotLookAtOrdersIsNotToldWhoseOrderItForgets(): void
    {
        $said = $this->tools([Capability::CUSTOMERS])->describe(self::tool('anonymise_order', Capability::CUSTOMERS), ['id' => $this->order], new Caller(1, null, false));

        self::assertNull($said, 'asked about as the tool and the id the caller sent');
    }

    public function testACallerWhoMayLookAtOrdersIsToldAsBefore(): void
    {
        $said = (string) $this->tools([Capability::CUSTOMERS, Capability::VIEW_ORDERS])->describe(self::tool('anonymise_order', Capability::CUSTOMERS), ['id' => $this->order], new Caller(1, null, false));

        self::assertStringStartsWith("Forgets the customer of order #{$this->order} (Jane Doe, jane@example.com) for good", $said);
    }

    public function testNoDescriptionOfAnOrdersMoneyOrMessagesTellsOfItWithoutTheRight(): void
    {
        $this->shop->orderPayments->markPaid($this->order, null);
        $tools = $this->tools([Capability::CUSTOMERS, Capability::VIEW_CATALOG, Capability::VIEW_MARKETING]);
        foreach ([
            'anonymise_order' => ['id' => $this->order],
            'mark_order_paid' => ['id' => $this->order],
            'refund_order' => ['id' => $this->order, 'amount' => '1'],
            'change_order_status' => ['id' => $this->order, 'status' => 'completed'],
            'restock_order' => ['id' => $this->order, 'lines' => [['line' => 0, 'quantity' => 1]]],
            'send_order_email' => ['id' => $this->order, 'kind' => 'order_received'],
            'add_order_note' => ['id' => $this->order, 'text' => 'Hello', 'for_customer' => true],
        ] as $name => $arguments) {
            $said = $tools->describe(self::tool($name, Capability::CUSTOMERS), $arguments, new Caller(1, null, false));
            foreach (['Jane', 'Doe', 'jane@example.com', 'Vitosha', 'Lamp'] as $theirs) {
                self::assertStringNotContainsString($theirs, (string) $said, "{$name} tells {$theirs}");
            }
        }
    }

    public function testEveryReadOfAnOrderRefusesACallerWithoutTheRight(): void
    {
        $reads = TestShownReads::of($this->shop, new FakeAuthorization(true, [Capability::CUSTOMERS, Capability::CATALOG, Capability::MARKETING, Capability::SETTINGS], 1));
        foreach ([
            'order' => fn(): mixed => $reads->order($this->order),
            'statusMove' => fn(): mixed => $reads->statusMove($this->order, OrderStatus::Completed),
            'emailRecipient' => fn(): mixed => $reads->emailRecipient($this->order, EmailKind::OrderReceived),
            'refunds' => fn(): mixed => $reads->refunds($this->order),
            'orderOfRefund' => static fn(): mixed => $reads->orderOfRefund(1),
            'orderOfPayment' => static fn(): mixed => $reads->orderOfPayment(1),
            'refundWorth' => fn(): mixed => $reads->refundWorth($this->order, new RefundWorthQuery([], false)),
            'returns' => fn(): mixed => $reads->returns($this->order),
            'orderOfReturn' => static fn(): mixed => $reads->orderOfReturn(1),
            'shipments' => fn(): mixed => $reads->shipments($this->order),
            'orderOfShipment' => static fn(): mixed => $reads->orderOfShipment(1),
        ] as $read => $asked) {
            try {
                $asked();
                self::fail("{$read} answered a caller who may not look at orders.");
            } catch (NotShownToCaller) {
                $this->addToAssertionCount(1);
            }
        }

        $allowed = TestShownReads::of($this->shop, new FakeAuthorization(true, [Capability::VIEW_ORDERS], 1));
        self::assertSame('jane@example.com', $allowed->order($this->order)->email);
        self::assertNull($allowed->orderOfRefund(999));
    }

    /**
     * Every read the owner offers is one this test or the one above asks: a new read is held to a right, or named
     * here as one whose view says its route's right is enough (Shows::ROUTES_RIGHT).
     */
    public function testEveryReadIsHeldToARight(): void
    {
        $byTheRoutesRight = ['giftCard', 'storeCredit', 'import'];
        $byTheOrdersRight = ['order', 'statusMove', 'emailRecipient', 'refunds', 'orderOfRefund', 'orderOfPayment', 'refundWorth', 'returns', 'orderOfReturn', 'shipments', 'orderOfShipment'];
        $byTheCatalogsRight = ['importRows'];
        $reads = array_map(static fn(\ReflectionMethod $method): string => $method->getName(), array_filter(new \ReflectionClass(ShownReads::class)->getMethods(\ReflectionMethod::IS_PUBLIC), static fn(\ReflectionMethod $method): bool => !$method->isConstructor()));
        sort($reads);
        $known = [...$byTheRoutesRight, ...$byTheOrdersRight, ...$byTheCatalogsRight];
        sort($known);

        self::assertSame($known, $reads);
    }

    /** @param list<string> $rights */
    private function tools(array $rights): AssistantTools
    {
        $as = new FakeAuthorization(true, $rights, 1);
        $reads = TestShownReads::of($this->shop, $as);
        $all = [
            new OrderMoneyDescription($reads, new ToldValues(self::createStub(ShopReads::class), $this->shop->content)),
            new ReturnDescription($reads),
            new CustomerMessageDescription($reads),
            new BalanceDescription($reads),
            new ImportDescription($reads),
        ];
        $descriptions = new class ($all) implements CallDescriptions {
            /** @param list<CallDescription> $all */
            public function __construct(private readonly array $all) {}

            public function all(): array
            {
                return $this->all;
            }
        };
        $sources = new class implements ToolSources {
            public function all(): array
            {
                return [];
            }
        };

        return new AssistantTools($sources, $as, $descriptions);
    }

    private static function tool(string $name, string $right): ToolDefinition
    {
        return new ToolDefinition($name, $name, $name, ['type' => 'object'], false, true, false, 'money', 'Ordering', $right);
    }
}
