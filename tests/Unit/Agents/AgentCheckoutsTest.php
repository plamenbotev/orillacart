<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\Dto\AgentCaller;
use OrillaCart\Agents\Application\Dto\LinkedBuyer;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Agents\Domain\Event\AgentCheckoutCompleted;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Tests\Fixtures\Agents\AgentShop;
use OrillaCart\Tests\Fixtures\Agents\CountingAgentActivityLog;
use OrillaCart\Tests\Fixtures\Agents\InMemoryAgentCheckouts;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use PHPUnit\Framework\TestCase;

/**
 * Shoppers' agents' checkouts: a request that is refused changes nothing (design 79), and what a change saves is
 * saved in a transaction, which the shop's stores check.
 */
final class AgentCheckoutsTest extends TestCase
{
    private const string AGENT = 'https://agent.example/profile';

    private AgentShop $agents;
    private TestShop $shop;
    private AgentCheckouts $checkouts;
    private InMemoryAgentCheckouts $sessions;
    private CountingAgentActivityLog $activity;
    private AgentCaller $caller;

    protected function setUp(): void
    {
        $this->agents = new AgentShop();
        $this->shop = $this->agents->shop;
        $this->checkouts = $this->agents->checkouts;
        $this->sessions = $this->agents->sessions;
        $this->activity = $this->agents->activity;
        $this->caller = new AgentCaller(self::AGENT);
    }

    public function testAnUpdateWithNoLinesIsRefusedAndTheCartKeepsWhatItHeld(): void
    {
        $id = $this->started();

        try {
            $this->checkouts->update($id, ['line_items' => []], $this->caller);
            self::fail('An empty list of lines is no checkout: "all" is said by leaving line_items out.');
        } catch (UcpError $e) {
            self::assertSame([400, 'invalid_request'], [$e->status, $e->ucpCode]);
        }

        self::assertSame([['prod_10', 2]], self::lines($this->checkouts->get($id, $this->caller)), 'the cart still holds its item');
    }

    public function testAnUpdateWithALineThatIsNoLineIsRefusedBeforeTheCartIsEmptied(): void
    {
        $id = $this->started();

        $this->expectException(UcpError::class);
        try {
            $this->checkouts->update($id, ['line_items' => [['item' => ['id' => 'prod_11'], 'quantity' => 1], ['item' => ['id' => 'prod_10'], 'quantity' => 0]]], $this->caller);
        } finally {
            self::assertSame([['prod_10', 2]], self::lines($this->checkouts->get($id, $this->caller)));
        }
    }

    public function testAnUpdateReplacesTheLinesInOneTransaction(): void
    {
        $id = $this->started();
        $before = $this->shop->transactions->outermost;

        $answer = $this->checkouts->update($id, ['line_items' => [['item' => ['id' => 'prod_11'], 'quantity' => 3]]], $this->caller);

        self::assertSame([['prod_11', 3]], self::lines($answer));
        self::assertSame($before + 2, $this->shop->transactions->outermost, 'emptying the cart, filling it again and the session are one change; what the agent is shown is kept in a second, once it was priced outside both (PLAN 1073)');
    }

    public function testAnUpdateThatLeavesTheLinesOutKeepsThem(): void
    {
        $id = $this->started();

        $answer = $this->checkouts->update($id, ['buyer' => ['email' => 'ada@shop.test']], $this->caller);

        self::assertSame([['prod_10', 2]], self::lines($answer));
    }

    /**
     * PLAN 1073: pricing the session asks the courier for its rates, which nothing asks inside a transaction; the
     * session is changed in one, priced after it, and what the agent was shown kept in another.
     */
    public function testTheCourierIsAskedForItsRatesOutsideAnyTransaction(): void
    {
        $this->shop->carriers->create(new SaveCarrier('Speedy', method: TestShipMethod::ID, methodSettings: ['account' => 'A-1']));

        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1]], 'fulfillment' => ['methods' => [['type' => 'shipping', 'destinations' => [['id' => 'home', 'street_address' => '1 Vitosha Blvd', 'address_locality' => 'Sofia', 'postal_code' => '1000', 'address_country' => 'BG']]]]]], $this->caller);

        self::assertIsArray($answer['fulfillment'] ?? null, 'priced with the courier\'s rates');
        self::assertStringContainsString('Economy', (string) json_encode($answer['fulfillment']));
    }

    /**
     * PLAN 1132: UCP counts amounts in ISO 4217's minor units, whatever decimals the shop shows: a shop of whole
     * forints tells an agent 199000 for 1990 Ft (fillér), not 1990, which an agent reads as 19.90 Ft.
     */
    public function testAmountsAreIsoMinorUnitsWhateverDecimalsTheShopShows(): void
    {
        $this->shop->settings->save(new \OrillaCart\Settings\Domain\StoreSettings(new \OrillaCart\Shared\Domain\Currency('HUF'), 0, \OrillaCart\Settings\Domain\WeightUnit::Kilogram, \OrillaCart\Settings\Domain\DimensionUnit::Centimetre, 'BG'));
        $this->shop->products->save(10, new SaveProduct('1990', weight: '1', stockMode: 'always_available'));

        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1]]], $this->caller);

        self::assertSame('HUF', $answer['currency'] ?? null);
        $lines = $answer['line_items'] ?? null;
        self::assertIsArray($lines);
        self::assertIsArray($lines[0] ?? null);
        self::assertIsArray($lines[0]['item'] ?? null);
        self::assertSame(199000, $lines[0]['item']['price'] ?? null);
    }

    /** PLAN 1153: a test order (design 62) ends the agent's session, but is no agent's sale: not counted, not told. */
    public function testTheTotalsAddUpToTheTotalWithAPaymentFeeAndADiscount(): void
    {
        $this->shop->paymentMethods->update('cash_on_delivery', new SavePaymentMethod('Cash on delivery', true, fee: '2', feeLabel: 'Cash on delivery fee'));
        $this->shop->coupons->create(new SaveCoupon('', 'order_amount', '1', 'One off', automatic: true));

        $answer = $this->checkouts->get($this->started(), $this->caller);

        self::assertIsArray($answer['totals'] ?? null);
        $totals = array_column($answer['totals'], 'amount', 'type');
        self::assertSame([600, -100, 200], [$totals['subtotal'] ?? null, $totals['discount'] ?? null, $totals['fee'] ?? null]);
        $total = $totals['total'] ?? null;
        unset($totals['total']);
        self::assertSame($total, array_sum($totals));
    }

    public function testATestOrderEndsTheSessionButIsNoAgentsSale(): void
    {
        $told = [];
        $this->shop->events->addListener(AgentCheckoutCompleted::class, static function (AgentCheckoutCompleted $event) use (&$told): void {
            $told[] = $event->orderId;
        });
        $tried = $this->sessions->find($this->started());
        $bought = $this->sessions->find($this->started());
        self::assertNotNull($tried);
        self::assertNotNull($bought);
        $this->activity->counted = [];

        $test = $this->agents->order([10 => 2], test: true);
        $this->checkouts->ordered($tried->shopCartId(), $test);
        $real = $this->agents->order([10 => 2]);
        $this->checkouts->ordered($bought->shopCartId(), $real);

        self::assertSame($test, $this->sessions->find($tried->id())?->orderId(), 'the session is the order\'s all the same');
        self::assertSame(['agent.example completed'], $this->activity->counted, 'only the real order counts');
        self::assertSame([$real], $told, 'and only it is told');
    }

    /**
     * PLAN 1017: the shop's words in a session's messages are translated, into the language the request is answered
     * in, as the storefront's are; text of the shop's own (a product's name) is not translated again.
     */
    public function testTheMessagesAreInTheLanguageTheRequestIsAnsweredIn(): void
    {
        $this->agents->language = '[de] ';

        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1], ['item' => ['id' => 'prod_999999'], 'quantity' => 1]]], $this->caller);

        $said = [];
        foreach (\is_array($answer['messages'] ?? null) ? $answer['messages'] : [] as $message) {
            self::assertIsArray($message);
            $said[] = $message['content'] ?? null;
        }
        self::assertContains('[de] The buyer\'s email is required.', $said);
        self::assertContains('[de] Where it ships is required: an address with its country.', $said);
        foreach ($said as $content) {
            self::assertIsString($content);
            self::assertStringStartsWith('[de] ', $content, 'every message is the shop\'s words, translated');
        }
    }

    /** PLAN 1331: a session made by a signed request opens to requests signed the same way for the same profile. */
    public function testASessionMadeByASignedRequestOpensOnlyToSignedRequestsOfItsPlatform(): void
    {
        $signed = new AgentCaller(self::AGENT, true);
        $lines = ['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2]]];
        $id = self::text($this->checkouts->create($lines, $signed)['id'] ?? null);
        $cart = self::text($this->checkouts->createCart($lines, $signed)['id'] ?? null);

        foreach ([$this->caller, new AgentCaller('https://other.example/profile', true)] as $other) {
            foreach ([
                fn(): array => $this->checkouts->get($id, $other),
                fn(): array => $this->checkouts->update($id, $lines, $other),
                fn(): array => $this->checkouts->complete($id, $other),
                fn(): array => $this->checkouts->cancel($id, $other),
            ] as $ask) {
                self::assertSame([404, 'not_found'], self::refused($ask));
            }
            foreach ([$this->checkouts->getCart($cart, $other), $this->checkouts->updateCart($cart, $lines, $other), $this->checkouts->cancelCart($cart, $other), $this->checkouts->create(['cart_id' => $cart], $other)] as $answer) {
                self::assertTrue($answer['error'] ?? null, 'answered as a cart that is not there');
            }
        }

        self::assertSame($id, $this->checkouts->get($id, $signed)['id'] ?? null);
        self::assertSame([['prod_10', 2]], self::lines($this->checkouts->getCart($cart, $signed)), 'the cart is as it was');
    }

    public function testASessionMadeUnsignedOpensByItsIdToRequestsThatNameItsProfile(): void
    {
        $id = $this->started();

        self::assertSame($id, $this->checkouts->get($id, $this->caller)['id'] ?? null);
        self::assertSame([404, 'not_found'], self::refused(fn(): array => $this->checkouts->get($id, new AgentCaller('https://other.example/profile'))));
    }

    /** PLAN 1331: the buyer's link names the session by an id of its own, which opens nothing of the agent's. */
    public function testTheBuyersLinkDoesNotSayTheSessionsId(): void
    {
        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2]], 'buyer' => ['email' => 'ada@shop.test']], $this->caller);
        $id = self::text($answer['id'] ?? null);
        $link = self::text($answer['continue_url'] ?? null);
        $handover = $this->agents->session($id)->handoverId();

        self::assertTrue(str_ends_with($link, $handover));
        self::assertStringNotContainsString(substr($id, 4), $link);
        self::assertSame([404, 'not_found'], self::refused(fn(): array => $this->checkouts->get($handover, $this->caller)));
        self::assertNull($this->checkouts->handover($id), 'nor does the session\'s id hand the cart over');
        self::assertSame($this->agents->session($id)->cartToken(), $this->checkouts->handover($handover));
    }

    /** PLAN 1331: once the buyer took the cart it is theirs: the agent sees what it last saw, and changes nothing. */
    public function testACartTheBuyerTookIsNoLongerTheAgentsToReadOrChange(): void
    {
        $id = $this->started();
        $session = $this->agents->session($id);
        $this->checkouts->handed($session->handoverId());
        $this->shop->cartAdding->add(new CartOwner($session->cartToken()), new AddToCart(11, quantity: 5));

        self::assertSame([['prod_10', 2]], self::lines($this->checkouts->get($id, $this->caller)), 'what the buyer added is not told');
        $changed = $this->checkouts->update($id, ['line_items' => [['item' => ['id' => 'prod_11'], 'quantity' => 1]]], $this->caller);
        self::assertStringContainsString('checkout_closed', (string) json_encode($changed['messages'] ?? null));
        $this->checkouts->cancel($id, $this->caller);

        $held = $this->shop->cartReads->contents(new CartOwner($session->cartToken()));
        self::assertNotNull($held);
        self::assertSame([2, 5], array_column($held->lines, 'quantity'), 'ended by the agent, the session leaves the buyer their cart');
        self::assertNull($this->checkouts->handover($session->handoverId()), 'and its link is over');
    }

    /** PLAN 1331: who the buyer is goes with the session, for a request that proves nothing. */
    public function testASessionThatIsOverNamesItsBuyerToASignedRequestOnly(): void
    {
        $details = ['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1]], 'buyer' => ['email' => 'ada@shop.test'], 'fulfillment' => ['methods' => [['type' => 'shipping', 'destinations' => [['id' => 'home', 'street_address' => '1 Vitosha Blvd', 'address_locality' => 'Sofia', 'postal_code' => '1000', 'address_country' => 'BG']]]]]];
        foreach ([[$this->caller, false], [new AgentCaller(self::AGENT, true), true]] as [$caller, $told]) {
            $id = self::text($this->checkouts->create($details, $caller)['id'] ?? null);
            self::assertStringContainsString('ada@shop.test', (string) json_encode($this->checkouts->get($id, $caller)), 'while it is open');

            $this->checkouts->handed($this->agents->session($id)->handoverId());
            $this->shop->clock->sleep(7 * 3600);
            $over = (string) json_encode($this->checkouts->get($id, $caller));

            self::assertSame($told, str_contains($over, 'ada@shop.test'));
            self::assertSame($told, str_contains($over, 'Vitosha'));
        }
    }

    /** PLAN 1331: a session made through a buyer's account link is handed to that customer, logged in, and nobody else. */
    public function testALinkedSessionIsHandedToItsCustomerAlone(): void
    {
        $linked = new AgentCaller(self::AGENT, false, new LinkedBuyer(5, 41, 'agent.example', [AgentLinks::CHECKOUT]));
        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1]], 'buyer' => ['email' => 'ada@shop.test']], $linked);
        $session = $this->agents->session(self::text($answer['id'] ?? null));

        foreach ([null, 42] as $other) {
            self::assertTrue($this->checkouts->isForAnother($session->handoverId(), $other));
            self::assertNull($this->checkouts->handover($session->handoverId(), $other));
            self::assertNull($this->checkouts->given($session->shopCartId(), $other));
        }
        self::assertFalse($this->checkouts->isForAnother($session->handoverId(), 41));
        self::assertSame($session->cartToken(), $this->checkouts->handover($session->handoverId(), 41));
        self::assertSame('ada@shop.test', $this->checkouts->given($session->shopCartId(), 41)['email'] ?? null);
    }

    /** PLAN 1331: an order is the agent's while its session is open, with something of the session in it. */
    public function testAnOrderCompletesOnlyAnOpenSessionWhoseItemsAreInIt(): void
    {
        $other = $this->agents->session($this->started());
        $this->checkouts->ordered($other->shopCartId(), $this->agents->order([11 => 1]));
        self::assertNull($this->agents->session($other->id())->orderId(), 'none of its items were ordered');

        $late = $this->agents->session($this->started());
        $order = $this->agents->order([10 => 2]);
        $this->shop->clock->sleep(7 * 3600);
        $this->checkouts->ordered($late->shopCartId(), $order);
        self::assertNull($this->agents->session($late->id())->orderId(), 'its time ran out');

        $open = $this->agents->session($this->started());
        $this->checkouts->ordered($open->shopCartId(), $order);
        self::assertSame($order, $this->agents->session($open->id())->orderId());
    }

    /**
     * @param \Closure(): mixed $ask
     *
     * @return array{int, string}|null
     */
    private static function refused(\Closure $ask): ?array
    {
        try {
            $ask();
        } catch (UcpError $e) {
            return [$e->status, $e->ucpCode];
        }

        return null;
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private function started(): string
    {
        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2]]], $this->caller);
        self::assertIsString($answer['id'] ?? null, 'a session was made');

        return $answer['id'];
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return list<array{mixed, mixed}> each line's item and quantity
     */
    private static function lines(array $answer): array
    {
        $lines = [];
        foreach (\is_array($answer['line_items'] ?? null) ? $answer['line_items'] : [] as $line) {
            self::assertIsArray($line);
            self::assertIsArray($line['item'] ?? null);
            $lines[] = [$line['item']['id'] ?? null, $line['quantity'] ?? null];
        }

        return $lines;
    }
}
