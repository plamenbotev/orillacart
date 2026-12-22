<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Domain\Event\ProductDeleting;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Extension\Event\Asked;
use OrillaCart\Extension\Event\Question;
use OrillaCart\Extension\Registry;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Domain\Event\OrderCancelling;
use OrillaCart\Ordering\Domain\Event\OrderDeleting;
use OrillaCart\Ordering\Domain\Event\OrderPlacing;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Platform\WordPress\Extensions\AskAddOns;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Returns\Application\Dto\AnswerReturn;
use OrillaCart\Returns\Application\Dto\DeclareWithdrawal;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Extension\AskedAddOn;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;

/** What add-ons are asked before a change (design 84, PLAN 1299): what is asked about, and what their answers do. */
final class AskAddOnsTest extends TestCase
{
    private TestShop $shop;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        AskedAddOn::forget();
        $this->logger = new MemoryLogger();
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $ask = new AskAddOns($this->extensions(static fn(Registry $registry) => $registry->add(AskedAddOn::class, static fn(): AskedAddOn => new AskedAddOn())), $this->shop->returns, $this->logger);
        $this->shop->events->addListener(OrderDeleting::class, $ask->deletingOrder(...), -100);
        $this->shop->events->addListener(OrderCancelling::class, $ask->cancellingOrder(...), -100);
        $this->shop->events->addListener(ProductDeleting::class, $ask->deletingProduct(...), -100);
    }

    protected function tearDown(): void
    {
        AskedAddOn::forget();
    }

    public function testAYesLetsEachChangeBeMade(): void
    {
        $order = $this->place();
        $this->cancel($order);
        $this->shop->orders->delete($order);
        $this->shop->products->mayDelete(20);

        self::assertSame(["cancel_order {$order}", "delete_order {$order}", 'delete_product 20'], AskedAddOn::$asked);
        self::assertSame([], $this->shop->orderRecords->orders);
    }

    public function testANoIsShownInTheAddOnsOwnWordsAndNothingChanges(): void
    {
        $order = $this->place();
        AskedAddOn::$answer = static fn(): string => "  100% booked: %s <b>of</b>\n%d places " . str_repeat('x', 400);

        $words = $this->refused('orillacart_plugin_refused', fn() => $this->cancel($order));

        self::assertStringStartsWith('100% booked: %s <b>of</b> %d places xxx', $words);
        self::assertSame(300, mb_strlen($words));
        self::assertSame('on_hold', $this->shop->orders->order($order)->status);

        $this->shop->orders->cancel($order);
        $this->refused('orillacart_plugin_refused', fn() => $this->shop->orders->delete($order));
        self::assertCount(1, $this->shop->orderRecords->orders);
        $this->refused('orillacart_plugin_refused', fn() => $this->shop->products->mayDelete(20));
        self::assertSame([], $this->logger->records, 'a no is an answer, not a problem');
    }

    /** What an adjuster promised is taken with the order, or there is no order. */
    public function testAnOrderAnAddOnRefusesIsNotPlaced(): void
    {
        $ask = new AskAddOns($this->extensions(static fn(Registry $registry) => $registry->add(AskedAddOn::class, static fn(): AskedAddOn => new AskedAddOn())), $this->shop->returns, $this->logger);
        $this->shop->events->addListener(OrderPlacing::class, $ask->placingOrder(...), -100);
        $this->shop->transactions->keeps($this->shop->orderRecords);
        $first = $this->place();
        self::assertSame(["place_order {$first}"], AskedAddOn::$asked);

        AskedAddOn::$answer = static fn(): string => 'Your points were used in another order.';
        self::assertSame('Your points were used in another order.', $this->refused('orillacart_plugin_refused', $this->place(...)));
        AskedAddOn::$answer = static fn(): never => throw new \RuntimeException('Table missing');
        $words = $this->refused('orillacart_plugin_no_answer', $this->place(...));

        self::assertStringNotContainsString(AskedAddOn::class, $words, 'the customer reads it');
        self::assertSame(AskedAddOn::class . '::mayPlace', $this->logger->records[0]['context']['callback'] ?? null);
        self::assertCount(1, $this->shop->orderRecords->orders);
    }

    public function testAnAddOnThatFailsToAnswerCountsAsANo(): void
    {
        $order = $this->place();
        $this->shop->orders->cancel($order);
        AskedAddOn::$answer = static fn(): never => throw new \RuntimeException('Table missing');

        $words = $this->refused('orillacart_plugin_no_answer', fn() => $this->shop->orders->delete($order));

        self::assertStringContainsString(AskedAddOn::class . '::mayDelete', $words);
        self::assertStringNotContainsString('Table missing', $words);
        self::assertSame('error', $this->logger->records[0]['level']);
        self::assertSame(AskedAddOn::class . '::mayDelete', $this->logger->records[0]['context']['callback'] ?? null);
        self::assertCount(1, $this->shop->orderRecords->orders);
    }

    public function testANoWithoutAReasonIsStillANo(): void
    {
        AskedAddOn::$answer = static fn(): string => " \n";

        self::assertStringContainsString('without saying why', $this->refused('orillacart_plugin_refused', fn() => $this->shop->products->mayDelete(20)));
    }

    public function testTheFirstNoEndsTheAsking(): void
    {
        $second = new class {
            public int $asked = 0;
            public ?string $no = null;

            #[Asked(Question::DeleteProduct)]
            public function may(): ?string
            {
                ++$this->asked;

                return $this->no;
            }
        };
        $ask = new AskAddOns($this->extensions(static function (Registry $registry) use ($second): void {
            $registry->add(AskedAddOn::class, static fn(): AskedAddOn => new AskedAddOn());
            $registry->add($second::class, static fn(): object => $second);
        }), $this->shop->returns, $this->logger);

        $ask->deletingProduct(new ProductDeleting(20));
        self::assertSame(1, $second->asked);
        AskedAddOn::$answer = static fn(): string => 'It is booked.';
        $this->refused('orillacart_plugin_refused', static fn() => $ask->deletingProduct(new ProductDeleting(20)));
        self::assertSame(1, $second->asked);
    }

    public function testNoAddOnIsAskedAboutAPaymentsOutcomeAMoveNotAllowedOrTestData(): void
    {
        AskedAddOn::$answer = static fn(): string => 'Never.';
        $this->shop->orders->cancel($this->place());
        self::assertTrue($this->shop->orderPayments->expireUnpaid($this->place(), 7));

        $paid = $this->place();
        $this->shop->orderPayments->markPaidByShop($paid, '', 7);
        $this->refused('orillacart_invalid_status_change', fn() => $this->cancel($paid));

        $test = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', self::address(), [new EditedItem(20, 1)], test: true), 7);
        $this->shop->orders->removeTest($test->number);

        self::assertSame([], AskedAddOn::$asked);
    }

    public function testNoAddOnKeepsAnOrderItsCustomerWithdrewFrom(): void
    {
        AskedAddOn::$answer = static fn(): string => 'Never.';
        $refused = $this->place();
        $this->shop->returns->withdraw(new DeclareWithdrawal($refused, 'ada@example.com', 'Ada Lovelace', 'ada@example.com'));
        $this->shop->returns->refuse($this->shop->returns->forOrder($refused)->returns[0]->id, new AnswerReturn('Too late.'), 7);
        $this->refused('orillacart_plugin_refused', fn() => $this->cancel($refused));

        $order = $this->place();
        $this->shop->returns->withdraw(new DeclareWithdrawal($order, 'ada@example.com', 'Ada Lovelace', 'ada@example.com'));
        $this->cancel($order);

        self::assertSame('cancelled', $this->shop->orders->order($order)->status);
    }

    public function testAMethodThatCouldNotAnswerLeavesItsAddOnOut(): void
    {
        $silent = new class {
            #[Asked(Question::DeleteOrder)]
            public function may(int $order): void {}
        };
        $greedy = new class {
            #[Asked(Question::DeleteOrder)]
            public function may(int $order, string $why): ?string
            {
                return $why === '' ? null : $why;
            }
        };
        foreach ([$silent, $greedy] as $addOn) {
            $logger = new MemoryLogger();
            $extensions = $this->extensions(static fn(Registry $registry) => $registry->add($addOn::class, static fn(): object => $addOn), $logger);

            self::assertSame([], $extensions->asked(Question::DeleteOrder));
            self::assertCount(1, $logger->records);
        }
    }

    public function testTheGuideListsEachQuestion(): void
    {
        $guide = (string) file_get_contents(\dirname(__DIR__, 4) . '/docs/extensions.md');
        foreach (Question::cases() as $question) {
            self::assertStringContainsString("| `Question::{$question->name}` |", $guide);
        }
    }

    /** @param \Closure(Registry): void $addOn */
    private function extensions(\Closure $addOn, ?MemoryLogger $logger = null): WordPressExtensions
    {
        $registrant = new readonly class ($addOn) implements Registrant {
            /** @param \Closure(Registry): void $addOn */
            public function __construct(private \Closure $addOn) {}

            public function register(Registry $registry): void
            {
                ($this->addOn)($registry);
            }
        };

        return LoneRegistry::with($logger ?? $this->logger, [$registrant]);
    }

    /**
     * @param \Closure(): mixed $change
     *
     * @return string the words the shop manager reads
     */
    private function refused(string $code, \Closure $change): string
    {
        try {
            $change();
        } catch (RuleViolation $e) {
            self::assertSame($code, $e->errorCode);

            return new GettextTranslations()->text($e->text);
        }
        self::fail('It was let through.');
    }

    private function cancel(int $order): void
    {
        $this->shop->orders->changeStatus($order, new ChangeOrderStatus('cancelled'), 7);
    }

    private function place(): int
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', self::address(), payment: 'bank_transfer'))->number;
    }

    private static function address(): AddressData
    {
        return new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }
}
