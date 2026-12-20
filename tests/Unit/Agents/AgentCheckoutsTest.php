<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Agents;

use OrillaCart\Agents\Application\AgentCheckouts;
use OrillaCart\Agents\Application\AgentEndpoints;
use OrillaCart\Agents\Application\UcpError;
use OrillaCart\Agents\Domain\Event\AgentCheckoutCompleted;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Tests\Fixtures\Agents\CountingAgentActivityLog;
use OrillaCart\Tests\Fixtures\Agents\InMemoryAgentCheckouts;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Ordering\FakeOrderLinks;
use PHPUnit\Framework\TestCase;

/**
 * Shoppers' agents' checkouts: a request that is refused changes nothing (design 79), and what a change saves is
 * saved in a transaction, which the shop's stores check.
 */
final class AgentCheckoutsTest extends TestCase
{
    private const string AGENT = 'https://agent.example/profile';

    private TestShop $shop;
    private AgentCheckouts $checkouts;
    private InMemoryAgentCheckouts $sessions;
    private CountingAgentActivityLog $activity;
    /** What the fake translations put before a sentence: the language the request is answered in. */
    private string $language = '';

    protected function setUp(): void
    {
        $this->shop = new TestShop(shippingMethods: [new TestShipMethod()]);
        $this->shop->content->add(10, 'Bottle');
        $this->shop->products->save(10, new SaveProduct('3', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(11, 'Cork');
        $this->shop->products->save(11, new SaveProduct('1', weight: '1', stockMode: 'always_available'));
        $this->checkouts = new AgentCheckouts(
            $this->sessions = new InMemoryAgentCheckouts($this->shop->transactions),
            $this->shop->cartReads,
            $this->shop->cartAdding,
            $this->shop->cartClearing,
            $this->shop->checkoutSummary,
            $this->shop->catalog,
            $this->shop->currencies,
            new FakeOrderLinks($this->shop->receipts),
            new class implements AgentEndpoints {
                public function profile(): string
                {
                    return 'https://shop.example/.well-known/ucp';
                }

                public function rest(): string
                {
                    return 'https://shop.example/ucp';
                }

                public function mcp(): string
                {
                    return 'https://shop.example/mcp';
                }

                public function shop(): string
                {
                    return 'https://shop.example/';
                }

                public function product(int $productId): string
                {
                    return 'https://shop.example/?p=' . $productId;
                }

                public function continueUrl(string $checkoutId): string
                {
                    return 'https://shop.example/continue/' . $checkoutId;
                }
            },
            new class (fn(): string => $this->language) implements Translations {
                /** @param \Closure(): string $language put before every translated sentence */
                public function __construct(private \Closure $language) {}

                public function text(Text|string $text): string
                {
                    return ($this->language)() . (\is_string($text) ? $text : Text::format($text->template, $text->values));
                }

                public function message(string $template, array $parameters = [], ?int $count = null): string
                {
                    return $template;
                }

                public function word(string $text, string $context = ''): string
                {
                    return $text;
                }

                public function plural(string $single, string $plural, int $count, string $context = ''): string
                {
                    return $count === 1 ? $single : $plural;
                }
            },
            $this->shop->clock,
            $this->shop->orders,
            $this->shop->events,
            $this->activity = new CountingAgentActivityLog(),
            $this->shop->customers,
            $this->shop->transactions,
        );
        // The shop's transactions, so a record written outside one is refused (PLAN 1190).
        $this->activity->transactions = $this->shop->transactions;
    }

    public function testAnUpdateWithNoLinesIsRefusedAndTheCartKeepsWhatItHeld(): void
    {
        $id = $this->started();

        try {
            $this->checkouts->update($id, ['line_items' => []]);
            self::fail('An empty list of lines is no checkout: "all" is said by leaving line_items out.');
        } catch (UcpError $e) {
            self::assertSame([400, 'invalid_request'], [$e->status, $e->ucpCode]);
        }

        self::assertSame([['prod_10', 2]], self::lines($this->checkouts->get($id)), 'the cart still holds its item');
    }

    public function testAnUpdateWithALineThatIsNoLineIsRefusedBeforeTheCartIsEmptied(): void
    {
        $id = $this->started();

        $this->expectException(UcpError::class);
        try {
            $this->checkouts->update($id, ['line_items' => [['item' => ['id' => 'prod_11'], 'quantity' => 1], ['item' => ['id' => 'prod_10'], 'quantity' => 0]]]);
        } finally {
            self::assertSame([['prod_10', 2]], self::lines($this->checkouts->get($id)));
        }
    }

    public function testAnUpdateReplacesTheLinesInOneTransaction(): void
    {
        $id = $this->started();
        $before = $this->shop->transactions->outermost;

        $answer = $this->checkouts->update($id, ['line_items' => [['item' => ['id' => 'prod_11'], 'quantity' => 3]]]);

        self::assertSame([['prod_11', 3]], self::lines($answer));
        self::assertSame($before + 2, $this->shop->transactions->outermost, 'emptying the cart, filling it again and the session are one change; what the agent is shown is kept in a second, once it was priced outside both (PLAN 1073)');
    }

    public function testAnUpdateThatLeavesTheLinesOutKeepsThem(): void
    {
        $id = $this->started();

        $answer = $this->checkouts->update($id, ['buyer' => ['email' => 'ada@shop.test']]);

        self::assertSame([['prod_10', 2]], self::lines($answer));
    }

    /**
     * PLAN 1073: pricing the session asks the courier for its rates, which nothing asks inside a transaction; the
     * session is changed in one, priced after it, and what the agent was shown kept in another.
     */
    public function testTheCourierIsAskedForItsRatesOutsideAnyTransaction(): void
    {
        $this->shop->carriers->create(new SaveCarrier('Speedy', method: TestShipMethod::ID, methodSettings: ['account' => 'A-1']));

        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1]], 'fulfillment' => ['methods' => [['type' => 'shipping', 'destinations' => [['id' => 'home', 'street_address' => '1 Vitosha Blvd', 'address_locality' => 'Sofia', 'postal_code' => '1000', 'address_country' => 'BG']]]]]], self::AGENT);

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

        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1]]], self::AGENT);

        self::assertSame('HUF', $answer['currency'] ?? null);
        $lines = $answer['line_items'] ?? null;
        self::assertIsArray($lines);
        self::assertIsArray($lines[0] ?? null);
        self::assertIsArray($lines[0]['item'] ?? null);
        self::assertSame(199000, $lines[0]['item']['price'] ?? null);
    }

    /** PLAN 1153: a test order (design 62) ends the agent's session, but is no agent's sale: not counted, not told. */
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

        $test = $this->order(true);
        $this->checkouts->ordered($tried->shopCartId(), $test);
        $real = $this->order(false);
        $this->checkouts->ordered($bought->shopCartId(), $real);

        self::assertSame($test, $this->sessions->find($tried->id())?->orderId(), 'the session is the order\'s all the same');
        self::assertSame(['agent.example completed'], $this->activity->counted, 'only the real order counts');
        self::assertSame([$real], $told, 'and only it is told');
    }

    private function order(bool $test): int
    {
        $this->shop->content->add(12, 'Tasting voucher');
        $this->shop->products->save(12, new SaveProduct('5', 'virtual'));

        return $this->shop->manualOrders->create(new CreateOrder('jane@example.com', new AddressData('Jane', 'Doe', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(12, 1)], test: $test), 7)->number;
    }

    /**
     * PLAN 1017: the shop's words in a session's messages are translated, into the language the request is answered
     * in, as the storefront's are; text of the shop's own (a product's name) is not translated again.
     */
    public function testTheMessagesAreInTheLanguageTheRequestIsAnsweredIn(): void
    {
        $this->language = '[de] ';

        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 1], ['item' => ['id' => 'prod_999999'], 'quantity' => 1]]], self::AGENT);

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

    private function started(): string
    {
        $answer = $this->checkouts->create(['line_items' => [['item' => ['id' => 'prod_10'], 'quantity' => 2]]], self::AGENT);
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
