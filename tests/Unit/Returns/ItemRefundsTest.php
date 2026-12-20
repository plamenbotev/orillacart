<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Extension\Cart\CartLineType;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\Cart\CheckedLine;
use OrillaCart\Extension\Cart\KeptCharge;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\RefundWorthQuery;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/**
 * PLAN 1133: what refunding some items is worth is the returns' answer (ReturnAmounts), asked of the server, not
 * worked out again by the admin's form: their deposits go back with them, a coupon whose least order what is kept
 * no longer meets is taken back, and a line's refunds add up to what it paid, to the last cent.
 */
final class ItemRefundsTest extends TestCase
{
    private TestShop $shop;
    private int $rate;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Bottle');
        $this->shop->products->save(10, new SaveProduct('3', weight: '1', stockMode: 'always_available'));
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('5', 'virtual'));
        $this->shop->content->add(30, 'Lamp');
        $this->shop->products->save(30, new SaveProduct('20', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '5')]))->rates[0]->id;
    }

    public function testBottlesNamedGoBackWithTheirDeposits(): void
    {
        $this->deposit();
        $number = $this->paid($this->cart([10, 6]), "rate:{$this->rate}");
        $deposit = array_values(array_filter($this->shop->orders->order($number)->charges, static fn(OrderLineView $line): bool => $line->type === 'charge'))[0]->position;

        $worth = $this->shop->itemRefunds->worth($number, new RefundWorthQuery([new RefundLine(0, 2)], shipping: true));
        self::assertSame(['11.5', [['line' => 0, 'quantity' => 2], ['line' => $deposit, 'quantity' => 2]]], [$worth->amount, $worth->lines], 'two bottles at 3, their deposits at 0.25, and the shipping');

        $this->shop->itemRefunds->refund($number, new MakeRefund(lines: [new RefundLine(0, 2)]), 7);

        $refund = $this->shop->refunds->forOrder($number)->refunds[0];
        self::assertSame(['6.5', [['line' => 0, 'quantity' => 2], ['line' => $deposit, 'quantity' => 2]]], [$refund->amount, $refund->lines], 'the amount left out is what they are worth, deposits and all');
    }

    public function testAChargeNamedByHandStaysAsNamed(): void
    {
        $this->deposit();
        $number = $this->paid($this->cart([10, 6]), "rate:{$this->rate}");
        $deposit = array_values(array_filter($this->shop->orders->order($number)->charges, static fn(OrderLineView $line): bool => $line->type === 'charge'))[0]->position;

        $worth = $this->shop->itemRefunds->worth($number, new RefundWorthQuery([new RefundLine(0, 2), new RefundLine($deposit, 1)]));

        self::assertSame(['6.25', [['line' => 0, 'quantity' => 2], ['line' => $deposit, 'quantity' => 1]]], [$worth->amount, $worth->lines]);
    }

    public function testADepositSetToNothingIsKeptBackNotAddedAgain(): void
    {
        $this->deposit();
        $number = $this->paid($this->cart([10, 6]), "rate:{$this->rate}");
        $deposit = array_values(array_filter($this->shop->orders->order($number)->charges, static fn(OrderLineView $line): bool => $line->type === 'charge'))[0]->position;
        // A request says what it means: the deposit left out goes with the bottles; named at 0, none of it does.
        $named = [new RefundLine(0, 2), new RefundLine($deposit, 0)];
        self::assertCount(0, Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator()->validate(new MakeRefund(lines: $named)), 'a charge named at 0 is a request the shop may make');

        $worth = $this->shop->itemRefunds->worth($number, new RefundWorthQuery($named));
        self::assertSame(['6', [['line' => 0, 'quantity' => 2]]], [$worth->amount, $worth->lines], 'two bottles at 3, their deposits kept (PLAN 1158)');

        $this->shop->itemRefunds->refund($number, new MakeRefund(lines: $named), 7);

        $refund = $this->shop->refunds->forOrder($number)->refunds[0];
        self::assertSame(['6', [['line' => 0, 'quantity' => 2]]], [$refund->amount, $refund->lines]);
    }

    public function testALinesRefundsAddUpToWhatItPaidToTheLastCent(): void
    {
        $this->shop->coupons->create(new SaveCoupon('OFF', 'order_amount', '5'));
        $owner = $this->cart([20, 3]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('OFF'));
        $number = $this->paid($owner, null);
        self::assertSame('10', $this->shop->orders->order($number)->total);

        $amounts = [];
        for ($i = 0; $i < 3; ++$i) {
            $amounts[] = $this->shop->itemRefunds->worth($number, new RefundWorthQuery([new RefundLine(0, 1)]))->amount;
            $this->shop->itemRefunds->refund($number, new MakeRefund(lines: [new RefundLine(0, 1)]), 7);
        }

        self::assertSame(['3.33', '3.33', '3.34'], $amounts);
        self::assertSame('refunded', $this->shop->orders->order($number)->status, 'no cent is left behind');
    }

    public function testACouponWhoseMinimumWhatIsKeptNoLongerMeetsIsTakenBack(): void
    {
        $this->shop->coupons->create(new SaveCoupon('BIG', 'order_amount', '10', minSubtotal: '30'));
        $owner = $this->cart([30, 2]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('BIG'));
        $number = $this->paid($owner, null);
        self::assertSame('30', $this->shop->orders->order($number)->total);

        $worth = $this->shop->itemRefunds->worth($number, new RefundWorthQuery([new RefundLine(0, 1)]));

        self::assertSame('10', $worth->amount, 'the lamp paid 15; the lamp kept is 20 of a 30 minimum, so the 5 of the code it had back');
    }

    public function testTheCouponsShareARefundByHandKeptBackIsRememberedAndGivenWithTheRest(): void
    {
        $number = $this->twoLampsWithABigCode();

        $this->shop->itemRefunds->refund($number, new MakeRefund(lines: [new RefundLine(0, 1)]), 7);
        self::assertSame(['10', '5'], [$this->shop->refunds->forOrder($number)->refunds[0]->amount, $this->shop->refunds->forOrder($number)->refunds[0]->couponsTaken], 'the first lamp kept back the code\'s 5, and says so');

        $worth = $this->shop->itemRefunds->worth($number, new RefundWorthQuery([new RefundLine(0, 1)]));
        self::assertSame('20', $worth->amount, 'the last lamp gives its 15 and the 5 the first kept back: all 30 that was paid (PLAN 1157)');
        $this->shop->itemRefunds->refund($number, new MakeRefund(lines: [new RefundLine(0, 1)]), 7);
        self::assertSame('refunded', $this->shop->orders->order($number)->status);
    }

    public function testARefundByHandOfANamedAmountKeepsBackOnlyWhatItDidNotGive(): void
    {
        $number = $this->twoLampsWithABigCode();

        // The shop gave the lamp's whole 15, the code's share with it.
        $this->shop->itemRefunds->refund($number, new MakeRefund('15', [new RefundLine(0, 1)]), 7);
        self::assertSame('0', $this->shop->refunds->forOrder($number)->refunds[0]->couponsTaken);

        self::assertSame('15', $this->shop->itemRefunds->worth($number, new RefundWorthQuery([new RefundLine(0, 1)]))->amount, 'nothing of the code is owed again');
    }

    private function twoLampsWithABigCode(): int
    {
        $this->shop->coupons->create(new SaveCoupon('BIG', 'order_amount', '10', minSubtotal: '30'));
        $owner = $this->cart([30, 2]);
        $this->shop->checkoutCodes->applyCoupon($owner, new CouponCode('BIG'));
        $number = $this->paid($owner, null);
        self::assertSame('30', $this->shop->orders->order($number)->total);

        return $number;
    }

    /**
     * @param array{int, int} $item
     */
    private function cart(array $item): CartOwner
    {
        return new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart($item[0], quantity: $item[1]))->newToken);
    }

    private function paid(CartOwner $owner, ?string $shipping): int
    {
        $number = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $shipping, payment: 'bank_transfer'))->number;
        $this->shop->orderPayments->markPaid($number, null);

        return $number;
    }

    private function deposit(): void
    {
        $this->shop->extensions->cartLineTypes = [new class implements CartLineType {
            public function id(): string
            {
                return 'bottle_deposit';
            }

            public function label(): string
            {
                return 'Deposit';
            }

            public function removable(): bool
            {
                return false;
            }

            public function lines(CheckedCart $cart): array
            {
                $bottles = array_sum(array_map(static fn(CheckedLine $line): int => $line->productId === 10 ? $line->quantity : 0, $cart->lines));

                return $bottles === 0 ? [] : [new KeptCharge('Bottle deposit', '0.25', $bottles, false, forProductIds: [10])];
            }
        }];
    }
}
