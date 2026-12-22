<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCart\Shared\Domain\Money as ShopMoney;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\MoneyCases;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

/** The script language's amounts reckon as the shop's do (MoneyCases), and refuse in the same words. */
final class ScriptMoneyTest extends TestCase
{
    #[DataProviderExternal(MoneyCases::class, 'all')]
    public function testItReckonsAsTheShopDoes(string $asked, string $amount, string|int $with, string $answer): void
    {
        try {
            $money = Money::of($amount);
            $got = (string) match ($asked) {
                'of' => $money,
                'add' => $money->add(Money::of((string) $with)),
                'subtract' => $money->subtract(Money::of((string) $with)),
                'times' => $money->times((int) $with),
                'rounded' => $money->rounded((int) $with),
                'format' => $money->format((int) $with),
                'toFixed' => $money->toFixed(),
                'compare' => $money->compare(Money::of((string) $with)),
                default => self::fail("Nothing asks {$asked}."),
            };
        } catch (Refusal $e) {
            $got = $e->errorCode;
        }

        self::assertSame($answer, $got);
    }

    public function testItRefusesInTheShopsWordsAtTheShopsLimit(): void
    {
        self::assertSame(self::shopSays(static fn(): ShopMoney => ShopMoney::of('ten')), self::says(static fn(): Money => Money::of('ten')));
        self::assertSame(self::shopSays(static fn(): ShopMoney => ShopMoney::of(ShopMoney::MAX)->times(2)), self::says(static fn(): Money => Money::of(Money::MAX)->times(2)));
    }

    public function testACurrencyIsThreeCapitalLettersAndNoMore(): void
    {
        self::assertSame([true, false, false, false, false], array_map(Money::isCurrency(...), ['EUR', 'eur', "EUR\n", 'EURO', '']));
    }

    /** @param \Closure(): Money $refused */
    private static function says(\Closure $refused): string
    {
        try {
            return (string) $refused();
        } catch (Refusal $e) {
            return $e->getMessage();
        }
    }

    /** @param \Closure(): ShopMoney $refused */
    private static function shopSays(\Closure $refused): string
    {
        try {
            return (string) $refused();
        } catch (RuleViolation $e) {
            return $e->getMessage();
        }
    }
}
