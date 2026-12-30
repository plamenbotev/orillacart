<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Coupons;

use OrillaCart\Coupons\Application\AddOnCoupons;
use OrillaCart\Coupons\Application\Dto\CouponQuery;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Marketing\Discount;
use OrillaCart\Extension\Marketing\NewCoupon;
use OrillaCart\Shared\Validation\CommandChecks;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/** Coupons add-ons make: with a code of the shop's making, theirs alone to take back, and not in the owner's way. */
final class AddOnCouponsTest extends TestCase
{
    private TestShop $shop;
    private AddOnCoupons $coupons;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->coupons = new AddOnCoupons($this->shop->coupons, new CommandChecks(Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()));
    }

    public function testACodeIsForOneOrderAndNobodyGuessesTheNext(): void
    {
        $ends = new \DateTimeImmutable('2030-02-01 10:00:00 UTC');
        $made = $this->coupons->create(new NewCoupon('Loyalty', Discount::Percent, '10', 'thanks', 'For coming back', $ends, minSubtotal: '20'));
        $other = $this->coupons->create(new NewCoupon('Loyalty', Discount::FreeShipping, uses: null, groupIds: [4]));

        self::assertMatchesRegularExpression('/^THANKS-[A-HJ-NP-Z2-9]{10}\z/', $made->code);
        self::assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{10}\z/', $other->code);
        $coupon = $this->shop->coupons->coupon($made->id);
        self::assertSame(['percent', 1, 'For coming back', 'Loyalty', false], [$coupon->kind, $coupon->usageLimit, $coupon->description, $coupon->madeBy, $coupon->advertised]);
        self::assertEquals($ends, new \DateTimeImmutable((string) $coupon->endsAt));
        $forGroup = $this->shop->coupons->coupon($other->id);
        self::assertSame([null, [4], []], [$forGroup->usageLimit, $forGroup->groupIds, $coupon->groupIds]);
    }

    public function testTheOwnersListLeavesThemOutAndASearchFindsThem(): void
    {
        $this->shop->coupons->create(new SaveCoupon('SPRING', 'percent', '10'));
        $made = $this->coupons->create(new NewCoupon('Loyalty', Discount::OrderAmount, '5'));
        $codes = fn(?string $search): array => array_column($this->shop->coupons->coupons(new CouponQuery($search))->coupons, 'code');

        self::assertSame([['SPRING'], [$made->code]], [$codes(null), $codes($made->code)]);
    }

    public function testOnlyWhoMadeItTakesItBack(): void
    {
        $own = $this->shop->coupons->create(new SaveCoupon('SPRING', 'percent', '10'));
        $made = $this->coupons->create(new NewCoupon('Loyalty', Discount::Percent, '10'));

        self::assertSame([false, false], [$this->coupons->withdraw('Another', $made->id), $this->coupons->withdraw('Loyalty', $own->id)]);
        self::assertSame([true, false], [$this->coupons->withdraw('Loyalty', $made->id), $this->coupons->withdraw('Loyalty', $made->id)]);
        self::assertSame(1, $this->shop->coupons->coupons(new CouponQuery())->total);
        self::assertSame(0, $this->shop->coupons->coupons(new CouponQuery($made->code))->total);
    }

    /** @return iterable<string, array{NewCoupon}> */
    public static function refused(): iterable
    {
        yield 'nobody\'s' => [new NewCoupon('', Discount::Percent, '10')];
        yield 'a name with a line in it' => [new NewCoupon("Loyalty\n", Discount::Percent, '10')];
        yield 'a prefix that is no code' => [new NewCoupon('Loyalty', Discount::Percent, '10', 'THANK YOU')];
        yield 'more than all of it' => [new NewCoupon('Loyalty', Discount::Percent, '110')];
        yield 'an amount that is none' => [new NewCoupon('Loyalty', Discount::OrderAmount, '-5')];
        yield 'nothing off' => [new NewCoupon('Loyalty', Discount::ItemAmount)];
        yield 'for no order' => [new NewCoupon('Loyalty', Discount::Percent, '10', uses: 0)];
    }

    #[DataProvider('refused')]
    public function testWhatMakesNoCouponIsRefused(NewCoupon $coupon): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->coupons->create($coupon);
    }
}
