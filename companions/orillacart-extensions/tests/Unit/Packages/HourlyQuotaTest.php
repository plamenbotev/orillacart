<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use PHPUnit\Framework\TestCase;

/** An extension's mail and HTTP calls are capped per hour across its runs; a run's host time counts against it. */
final class HourlyQuotaTest extends TestCase
{
    public function testTheCapIsCountedPerExtensionAndStopsTheRun(): void
    {
        $limiter = new class implements RateLimiter {
            /** @var array<string, int> */
            public array $hits = [];

            public function hit(string $guard, string $caller, ?array $limit = null): ?int
            {
                $this->hits[$guard . '|' . $caller] = ($this->hits[$guard . '|' . $caller] ?? 0) + 1;

                return $this->hits[$guard . '|' . $caller] > 2 ? 600 : null;
            }
        };
        $quota = new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...), $limiter), self::createStub(WhoAsks::class));
        $mailer = new Context(HostCatalog::of([]), new Budget(), new Grant('mailer'));
        $other = new Context(HostCatalog::of([]), new Budget(), new Grant('other'));

        $quota->take($mailer, HourlyQuota::EMAILS, 'emails');
        $quota->take($mailer, HourlyQuota::EMAILS, 'emails');
        $quota->take($other, HourlyQuota::EMAILS, 'emails');
        $quota->take($mailer, HourlyQuota::HTTP, 'HTTP calls');
        try {
            $quota->take($mailer, HourlyQuota::EMAILS, 'emails');
            self::fail('over the cap');
        } catch (LimitReached $e) {
            // A limit of the host's: the script cannot catch it (PLAN 1085).
            self::assertNotContains(\OrillaCartExtensions\Scripting\Domain\Catchable::class, class_implements($e));
            self::assertSame('The extension made its emails for this hour; try again in 10 minutes', $e->getMessage());
            self::assertSame(['retry_after' => 600], $e->data);
        }
        self::assertSame(['addon:extension_emails|extension:mailer' => 3, 'addon:extension_emails|extension:other' => 1, 'addon:extension_http|extension:mailer' => 1], $limiter->hits);
    }

    public function testOneVisitorSpendsAShareAndAllOfThemLeaveSomeToTheShop(): void
    {
        $visitor = null;
        $asks = self::createStub(WhoAsks::class);
        $asks->method('visitor')->willReturnCallback(static function () use (&$visitor): ?string {
            return $visitor;
        });
        $quota = new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...)), $asks);
        $page = new Context(HostCatalog::of([]), new Budget(), new Grant('mailer'));
        $gateway = new Context(HostCatalog::of([]), new Budget(), new Grant('mailer'), true);
        $spend = static function (Context $c) use ($quota): int {
            $made = 0;
            while (true) {
                try {
                    $quota->take($c, HourlyQuota::HTTP, 'HTTP calls');
                } catch (LimitReached) {
                    return $made;
                }
                ++$made;
            }
        };

        foreach (['ip:1', 'ip:2', 'ip:3', 'ip:4'] as $visitor) {
            self::assertSame(100, $spend($page), 'a fifth each');
        }
        $visitor = 'ip:5';
        self::assertSame(0, $spend($page), 'four fifths for all of them');
        $quota->take($gateway, HourlyQuota::HTTP, 'HTTP calls');
        $visitor = null;
        self::assertSame(99, $spend($page), 'the rest is the shop\'s own work');
    }

    public function testAPaymentProvidersFewAddressesSpendHalf(): void
    {
        $asks = self::createStub(WhoAsks::class);
        $asks->method('visitor')->willReturn('ip:provider');
        $quota = new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...)), $asks);
        $gateway = new Context(HostCatalog::of([]), new Budget(), new Grant('pay'), true);
        for ($i = 0; $i < 250; ++$i) {
            $quota->take($gateway, HourlyQuota::HTTP, 'HTTP calls');
        }
        $this->expectException(LimitReached::class);
        $this->expectExceptionMessage('One visitor had the extension make their share of its HTTP calls for this hour');
        $quota->take($gateway, HourlyQuota::HTTP, 'HTTP calls');
    }

    public function testAnHourTakesFiftyEmailsAndFiveHundredCalls(): void
    {
        $limits = LimitsInMemory::with(ExtensionLimits::register(...));
        foreach ([HourlyQuota::EMAILS => 50, HourlyQuota::HTTP => 500] as $name => $most) {
            for ($i = 0; $i < $most; ++$i) {
                self::assertNull($limits->hit($name, 'extension:mailer'));
            }
            self::assertNotNull($limits->hit($name, 'extension:mailer'));
        }
    }

    public function testTheTimeLeftShrinksAndRunsOut(): void
    {
        $context = new Context(HostCatalog::of([]), new Budget(seconds: 0.05));
        $left = $context->secondsLeft();
        self::assertGreaterThan(0.0, $left);
        self::assertLessThanOrEqual(0.05, $left);

        usleep(60000);
        $this->expectException(BudgetExceeded::class);
        $context->secondsLeft();
    }

    public function testAHostCallThatWaitedStopsTheRunAtTheNextCall(): void
    {
        $slow = new HostFunction('slow', static function (Context $c): bool {
            usleep(60000);

            return true;
        }, 0, 0, 'slow(): waits');
        $context = new Context(HostCatalog::of([$slow]), new Budget(seconds: 0.05));

        self::assertTrue($context->call('slow', []));
        $this->expectException(BudgetExceeded::class);
        $context->call('slow', []);
    }
}
