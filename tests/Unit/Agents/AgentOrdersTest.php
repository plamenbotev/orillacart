<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\Dto\AgentCaller;
use OrillaCart\Agents\Application\Dto\LinkedBuyer;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Shipping\Domain\Consignment;
use OrillaCart\Shipping\Domain\ParcelTracking;
use OrillaCart\Tests\Fixtures\Agents\AgentShop;
use PHPUnit\Framework\TestCase;

/** PLAN 1331: an agent is told of its own session's items in an order, and of the whole only by the buyer's link. */
final class AgentOrdersTest extends TestCase
{
    private const string AGENT = 'https://agent.example/profile';

    private AgentShop $agents;

    protected function setUp(): void
    {
        $this->agents = new AgentShop();
    }

    public function testAnOrderOfNothingButTheSessionsItemsIsToldWhole(): void
    {
        [$session, $order] = $this->bought([10 => 2]);

        $answer = $this->agents->orders->get((string) $order, new AgentCaller(self::AGENT, true));

        self::assertSame($session->id(), $answer['checkout_id'] ?? null);
        self::assertSame(['prod_10'], self::items($answer));
        self::assertSame(['subtotal' => 600, 'fulfillment' => 500, 'tax' => 0, 'total' => 1100], self::totals($answer));
        self::assertArrayNotHasKey('messages', $answer);
    }

    public function testWhatTheBuyerAddedIsNotToldToTheAgent(): void
    {
        [$session, $order] = $this->bought([10 => 2, 11 => 4]);
        $this->ship($order, [1 => 4], 'CORKS-1');
        $this->ship($order, [0 => 2], 'BOTTLES-1');
        $this->agents->shop->refunds->refund($order, new MakeRefund('4', [new RefundLine(1, 4)], outside: true), 7);
        $this->agents->shop->refunds->refund($order, new MakeRefund('3', [new RefundLine(0, 1)], outside: true), 7);

        foreach ([$this->agents->orders->get((string) $order, new AgentCaller(self::AGENT, true)), $this->agents->orders->forSession($session)] as $answer) {
            self::assertSame(['prod_10'], self::items($answer));
            self::assertSame(['subtotal' => 600, 'tax' => 0, 'total' => 600], self::totals($answer), 'without the shipping, which is the whole order\'s');
            $said = (string) json_encode($answer);
            self::assertStringContainsString('BOTTLES-1', $said);
            foreach (['CORKS-1', 'Cork', 'prod_11', '"li_1"'] as $theirs) {
                self::assertStringNotContainsString($theirs, $said);
            }
            self::assertIsArray($answer['adjustments']);
            self::assertCount(1, $answer['adjustments'], 'the refund of the buyer\'s own item is theirs');
            self::assertStringContainsString('items_of_the_session', $said);
        }
    }

    public function testARefundOfTheSessionsAndOtherItemsTogetherIsToldWithoutItsAmount(): void
    {
        [, $order] = $this->bought([10 => 2, 11 => 4]);
        $this->agents->shop->refunds->refund($order, new MakeRefund('5', [new RefundLine(0, 1), new RefundLine(1, 2)], outside: true), 7);

        $answer = $this->agents->orders->get((string) $order, new AgentCaller(self::AGENT, true));

        self::assertIsArray($answer['adjustments']);
        self::assertIsArray($answer['adjustments'][0] ?? null);
        self::assertArrayNotHasKey('totals', $answer['adjustments'][0]);
        self::assertSame([['id' => 'li_0', 'quantity' => -1]], $answer['adjustments'][0]['line_items'] ?? null);
    }

    public function testTheBuyersLinkThatReadsOrdersIsToldTheWholeOrder(): void
    {
        [, $order] = $this->bought([10 => 2, 11 => 4], $customer = $this->agents->shop->accounts->add('ada@shop.test'));
        $link = static fn(int $customer): AgentCaller => new AgentCaller(self::AGENT, false, new LinkedBuyer(5, $customer, 'agent.example', [AgentLinks::ORDERS]));

        self::assertSame(['prod_10', 'prod_11'], self::items($this->agents->orders->get((string) $order, $link($customer))));
        $this->expectExceptionObject(new UcpError(404, 'not_found', 'There is no order here.'));
        $this->agents->orders->get((string) $order, $link($customer + 1));
    }

    public function testAnOrderIsToldToTheProvenPlatformOfItsSessionOnly(): void
    {
        [, $order] = $this->bought([10 => 2]);

        foreach ([new AgentCaller(self::AGENT), new AgentCaller('https://other.example/profile', true)] as $caller) {
            try {
                $this->agents->orders->get((string) $order, $caller);
                self::fail('not told');
            } catch (UcpError $e) {
                self::assertSame(404, $e->status);
            }
        }
    }

    /**
     * An order placed from a session of two bottles, with what the buyer had in it by then.
     *
     * @param array<int, int> $items
     *
     * @return array{AgentCheckout, int}
     */
    private function bought(array $items, ?int $customer = null): array
    {
        $id = $this->agents->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2]]], new AgentCaller(self::AGENT))['id'] ?? null;
        self::assertIsString($id);
        $session = $this->agents->session($id);
        $order = $this->agents->order($items, customerId: $customer);
        $this->agents->checkouts->ordered($session->shopCartId(), $order);

        return [$this->agents->session($id), $order];
    }

    /** @param array<int, int> $lines how many of each line */
    private function ship(int $order, array $lines, string $number): void
    {
        $this->agents->shop->transactions->run(fn() => $this->agents->shop->consignmentRecords->save(Consignment::sent($order, 'Speedy', [new ParcelTracking($number)], $this->agents->shop->clock->now(), $lines)));
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return list<mixed>
     */
    private static function items(array $answer): array
    {
        self::assertIsArray($answer['line_items'] ?? null);

        return array_values(array_map(static fn(mixed $line): mixed => \is_array($line) && \is_array($line['item'] ?? null) ? $line['item']['id'] ?? null : null, $answer['line_items']));
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return array<mixed>
     */
    private static function totals(array $answer): array
    {
        self::assertIsArray($answer['totals'] ?? null);

        return array_column($answer['totals'], 'amount', 'type');
    }
}
