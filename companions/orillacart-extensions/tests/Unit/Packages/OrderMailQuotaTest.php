<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Marketing\Coupons;
use OrillaCart\Extension\Marketing\Discount;
use OrillaCart\Extension\Marketing\MadeCoupon;
use OrillaCart\Extension\Marketing\NewCoupon;
use OrillaCart\Extension\Notifications\Emails;
use OrillaCart\Extension\Order\CreatesOrders;
use OrillaCart\Extension\Order\NewOrderRequest;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnLimits;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\Extension\ShopInMemory;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ShopFunctions;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use OrillaCartExtensions\Tests\Fixtures\Packages\ShopInTests;
use OrillaCartExtensions\Tests\Fixtures\Scripting\MarkupInMemory;
use PHPUnit\Framework\TestCase;

/** An order an extension places with the customer emailed sends mail as shop.email.send does, and is held to the same caps. */
final class OrderMailQuotaTest extends TestCase
{
    /** @var list<NewOrderRequest> */
    private array $placed = [];
    private FakeLanguages $shown;
    /** @var list<NewCoupon> */
    private array $coupons = [];
    /** @var list<string> */
    private array $withdrawn = [];

    protected function setUp(): void
    {
        $this->shown = new FakeLanguages('en_US');
    }

    /** @var list<string> */
    private array $hits = [];
    /** @var list<string> the bodies mailed */
    private array $mailed = [];
    /** @var list<?string> */
    private array $languages = [];

    public function testEmailingTheCustomerNeedsTheMailPermission(): void
    {
        $context = $this->context(['orders:create']);

        try {
            $context->call('shop.orders.create', [self::order(true)]);
            self::fail('mail without email:send');
        } catch (ScriptError $e) {
            self::assertStringContainsString('email:send', $e->getMessage());
        }
        self::assertSame([], $this->placed);
        self::assertSame([], $this->hits);
    }

    public function testEmailingTheCustomerCountsAgainstTheRunAndTheHour(): void
    {
        $context = $this->context(['orders:create', 'email:send']);

        $this->place($context, self::order(true));

        self::assertCount(1, $this->placed);
        self::assertSame(1, $context->used()['emails']);
        self::assertSame([HourlyQuota::EMAILS, HourlyQuota::ORDERS], $this->hits, 'the mail, and the order itself');
    }

    public function testAnEmailLeadsToTheShopAndTheSitesAgreedToAlone(): void
    {
        $body = '<p><a href="https://shop.test/a">a</a><a href="https://agreed.example/b">b</a><a href="https://evil.example/?e=ada">c</a></p>';

        self::assertTrue($this->context(['email:send'])->call('shop.email.send', ['ada@example.com', 'Hi', $body]));
        self::assertSame('owner@shop.example', $this->context(['email:send'])->call('shop.email.shop_address', []));
        self::assertSame(['<p><a href="https://shop.test/a">a</a><a href="https://agreed.example/b">b</a><a>c</a></p>'], $this->mailed);
    }

    public function testAnEmailAndItsWordsAreInTheReadersLanguage(): void
    {
        $context = $this->context(['email:send']);

        self::assertSame('de_DE', $context->call('in_language', ['de_DE', Ops::made(fn(): string => $this->shown->current(), 0, 0)]));
        self::assertSame('en_US', $this->shown->current());
        $context->call('shop.email.send', ['ada@example.com', 'Danke', '<p>Danke</p>', null, 'de_DE']);
        $context->call('shop.email.send', ['bob@example.com', 'Thanks', '<p>Thanks</p>']);
        self::assertSame(['de_DE', null], $this->languages);
        foreach ([['../de', Ops::made(static fn(): null => null, 0, 0), 'not a language'], ['de_DE', 'words', 'Cannot call']] as [$language, $work, $says]) {
            try {
                $context->call('in_language', [$language, $work]);
                self::fail('Taken: ' . $says);
            } catch (ScriptError $e) {
                self::assertStringContainsString($says, $e->getMessage());
            }
        }
    }

    public function testAnExtensionMakesCouponsOfItsOwnAndEachCountsAgainstTheHour(): void
    {
        $context = $this->context(['coupons:make']);

        self::assertSame(['id' => 5, 'code' => 'THANKS-X'], $context->call('shop.coupons.create', [['discount' => 'percent', 'amount' => 10, 'prefix' => 'THANKS', 'uses' => null, 'product_ids' => [3], 'group_ids' => [4]]]));
        self::assertTrue($context->call('shop.coupons.withdraw', [5]));
        self::assertEquals([new NewCoupon('extension:placer', Discount::Percent, '10', 'THANKS', uses: null, productIds: [3], groupIds: [4])], $this->coupons);
        self::assertSame(['extension:placer|5'], $this->withdrawn);
        self::assertSame([HourlyQuota::COUPONS], $this->hits);
        foreach ([[['discount' => 'buy_get'], 'discount is one of'], [['discount' => 'percent', 'code' => 'FREE'], 'code'], [['discount' => 'percent', 'combines' => 'no'], 'true or false']] as [$coupon, $says]) {
            try {
                $context->call('shop.coupons.create', [$coupon]);
                self::fail('Taken: ' . $says);
            } catch (ScriptError $e) {
                self::assertStringContainsString($says, $e->getMessage());
            }
        }
    }

    public function testOverTheRunsEmailsNoOrderIsPlaced(): void
    {
        $context = $this->context(['orders:create', 'email:send'], new Budget(emails: 0));

        $this->expectException(BudgetExceeded::class);
        try {
            $context->call('shop.orders.create', [self::order(true)]);
        } finally {
            self::assertSame([], $this->placed);
        }
    }

    public function testAnOrderThatMailsNoOneCountsNoMail(): void
    {
        $context = $this->context(['orders:create']);

        $this->place($context, self::order(false));
        $this->place($context, ['test' => true] + self::order(true));

        self::assertCount(2, $this->placed);
        self::assertSame(0, $context->used()['emails']);
        self::assertSame([HourlyQuota::ORDERS, HourlyQuota::ORDERS], $this->hits, 'each counts as an order of the hour, the test order too (it holds stock until removed), and no mail does');
    }

    /** @param array<string, mixed> $order */
    private function place(Context $context, array $order): void
    {
        try {
            $context->call('shop.orders.create', [$order]);
        } catch (ScriptFailure) {
            // The stand-in shop refuses every order once it has seen it.
        }
    }

    /** @return array<string, mixed> */
    private static function order(bool $emailCustomer): array
    {
        return ['email' => 'anyone@example.test', 'billing' => ['first_name' => 'A', 'last_name' => 'B', 'street' => 'S 1', 'city' => 'C', 'postcode' => '1000', 'country' => 'DE'], 'items' => [['product_id' => 1, 'quantity' => 1]], 'email_customer' => $emailCustomer];
    }

    /** @param list<string> $permissions */
    private function context(array $permissions, ?Budget $budget = null): Context
    {
        $orders = new class (function (NewOrderRequest $request): void {
            $this->placed[] = $request;
        }) implements CreatesOrders {
            public function __construct(private readonly \Closure $record) {}

            public function create(NewOrderRequest $request): OrderSummary
            {
                ($this->record)($request);

                throw new \InvalidArgumentException('Not placed here.');
            }

            public function quote(NewOrderRequest $request): \OrillaCart\Extension\Order\OrderQuote
            {
                throw new \InvalidArgumentException('Not quoted here.');
            }
        };
        $registry = self::createStub(Registry::class);
        $registry->method('orderCreation')->willReturn($orders);
        $emails = self::createStub(Emails::class);
        $emails->method('shopAddress')->willReturn('owner@shop.example');
        $emails->method('send')->willReturnCallback(function (string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): bool {
            $this->mailed[] = $html;
            $this->languages[] = $language;

            return true;
        });
        $registry->method('emails')->willReturn($emails);
        $coupons = self::createStub(Coupons::class);
        $coupons->method('create')->willReturnCallback(function (NewCoupon $coupon): MadeCoupon {
            $this->coupons[] = $coupon;

            return new MadeCoupon(5, 'THANKS-X');
        });
        $coupons->method('withdraw')->willReturnCallback(function (string $madeBy, int $id): bool {
            $this->withdrawn[] = $madeBy . '|' . $id;

            return true;
        });
        $registry->method('coupons')->willReturn($coupons);
        $registry->method('shop')->willReturn(ShopInMemory::with(languages: $this->shown));
        $limiter = new class (function (string $guard): void {
            $this->hits[] = substr($guard, \strlen(AddOnLimits::PREFIX));
        }) implements RateLimiter {
            public function __construct(private readonly \Closure $record) {}

            public function hit(string $guard, string $caller, ?array $limit = null): ?int
            {
                ($this->record)($guard);

                return null;
            }
        };
        $functions = new ShopFunctions(static fn(): Registry => $registry, new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...), $limiter), self::createStub(WhoAsks::class)), static fn(): never => throw new \LogicException('Marks are not in this test.'), new \Symfony\Component\Clock\MockClock(), MarkupInMemory::with(sites: ['agreed.example']), new FilesUnderTest(), ShopInTests::with());

        return new Context(HostCatalog::of($functions->functions()), $budget ?? new Budget(), new Grant('placer', $permissions));
    }
}
