<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Inventory\Application\Dto\SaveStockroom;
use OrillaCart\Inventory\Application\Dto\SetStockLevel;
use OrillaCart\Inventory\Application\Dto\SetStockLevels;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Inventory\TestStock;
use PHPUnit\Framework\TestCase;

/**
 * Checkout, an order the shop takes and an order the shop edits lock the same rows: the items' stock, the
 * customer's turn at a first order, the coupons. Taken in one order by all three, two of them at once wait for
 * each other; taken in different orders, each can hold what the other waits for, and the database gives one up
 * (PLAN 1146). As RefundsTest does for refunds.
 */
final class OrderLockOrderTest extends TestCase
{
    /** The kinds of rows, in the order every path locks them; an edit locks its order before them all. */
    private const array RANK = ['stock' => 1, 'turn' => 2, 'coupon' => 3];

    private TestShop $shop;
    private AddressData $sofia;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', 'virtual'));
        $this->shop->content->add(20, 'Shade');
        $this->shop->products->save(20, new SaveProduct('10', 'virtual'));
        $room = $this->shop->stockrooms->create(new SaveStockroom('Sofia'))->id;
        TestStock::set($this->shop->stock, StockItemRef::product(10), new SetStockLevels([new SetStockLevel($room, 50)]));
        TestStock::set($this->shop->stock, StockItemRef::product(20), new SetStockLevels([new SetStockLevel($room, 50)]));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->coupons->create(new SaveCoupon('', 'percent', '10', 'Welcome', firstOrderOnly: true, automatic: true));
        $this->sofia = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }

    public function testCheckoutManualOrdersAndEditingLockStockThenTheFirstOrderTurnThenTheCoupons(): void
    {
        $paths = [];
        $mark = \count($this->shop->transactions->locks);
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', $this->sofia, payment: 'bank_transfer'));
        $paths['checkout'] = \array_slice($this->shop->transactions->locks, $mark);

        $mark = \count($this->shop->transactions->locks);
        $this->shop->manualOrders->create(new CreateOrder('grace@example.com', $this->sofia, [new EditedItem(10, 1)], payment: 'bank_transfer'), 7);
        $paths['an order the shop takes'] = \array_slice($this->shop->transactions->locks, $mark);

        $mark = \count($this->shop->transactions->locks);
        $this->shop->editing->edit($placed->number, new EditOrderItems([new EditedItem(20, 2), new EditedItem(10, 1)]), 7);
        $paths['an edit'] = \array_slice($this->shop->transactions->locks, $mark);

        foreach ($paths as $path => $locks) {
            $kinds = array_map(static fn(array $lock): string => explode(':', $lock[1], 2)[0], $locks);
            foreach (['stock', 'turn', 'coupon'] as $kind) {
                self::assertContains($kind, $kinds, "{$path} locks the {$kind}");
            }
            self::assertSame([], self::outOfOrder($locks), "{$path} locks the rows in one order");
        }
        self::assertSame('order', explode(':', $paths['an edit'][0][1], 2)[0], 'an edit locks its order first');
    }

    public function testMoneyForAClosedOrderLocksItsStockBeforeItsCoupons(): void
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', $this->sofia, payment: 'bank_transfer'));
        $this->shop->orderPayments->fail($placed->number, 'The payment failed.');

        $mark = \count($this->shop->transactions->locks);
        self::assertNull($this->shop->orderPayments->paidAfterClosing($placed->number, 'TX-LATE'));
        $locks = \array_slice($this->shop->transactions->locks, $mark);

        $kinds = array_map(static fn(array $lock): string => explode(':', $lock[1], 2)[0], $locks);
        self::assertContains('stock', $kinds, 'the money takes the stock again');
        self::assertContains('coupon', $kinds, 'and counts the coupon again');
        self::assertSame('order', $kinds[0], 'it locks its order first');
        self::assertSame([], self::outOfOrder($locks), 'money that came late locks the rows in the one order (PLAN 1155)');
    }

    /**
     * The locks taken after one of a later kind in the same transaction: a row first locked once rows of a kind
     * that comes after it are held.
     *
     * @param list<array{int, string}> $locks
     *
     * @return list<string>
     */
    private static function outOfOrder(array $locks): array
    {
        $held = [];
        $highest = [];
        $wrong = [];
        foreach ($locks as [$transaction, $row]) {
            if (isset($held[$transaction][$row])) {
                continue;
            }
            $held[$transaction][$row] = true;
            $kind = explode(':', $row, 2)[0];
            $rank = self::RANK[$kind] ?? null;
            if ($rank === null) {
                continue;
            }
            if ($rank < ($highest[$transaction] ?? -1)) {
                $wrong[] = $row;
            }
            $highest[$transaction] = max($highest[$transaction] ?? -1, $rank);
        }

        return $wrong;
    }
}
