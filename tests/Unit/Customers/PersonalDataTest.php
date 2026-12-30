<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Customers;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\AdjustOrderPrice;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Customers\Application\Dto\SaveCustomerGroup;
use OrillaCart\Customers\Application\Dto\SetCustomerGroups;
use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Application\Dto\AdjustBalance;
use OrillaCart\GiftCards\Application\Dto\IssueGiftCard;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Application\OrderSummaries;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class PersonalDataTest extends TestCase
{
    private TestShop $shop;
    private AddressData $address;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->address = new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }

    public function testAPersonsOrdersAndAddressesAreExported(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $ordered = $this->place(new CartOwner(null, $ada));
        $asGuest = $this->place(new CartOwner(null), 'ADA@example.com');
        $this->place(new CartOwner(null), 'grace@example.com');

        $export = $this->shop->personalData->export('ada@example.com', 1);

        self::assertTrue($export['done']);
        $saved = $this->shop->customers->customer($ada)->addresses[0]->id;
        self::assertSame(['orillacart-account-address-' . $saved, 'orillacart-order-' . $ordered->number, 'orillacart-order-' . $asGuest->number], array_values(array_filter(array_column($export['items'], 'id'), static fn(string $id): bool => $id !== 'orillacart-account-cart')), 'the account, then the orders by account and by email, oldest first');
        self::assertSame('Ada Lovelace, 1 Vitosha Blvd, Sofia, 1000, BG, +359 2 000 0000', $export['items'][0]['data'][0]['value']);
        $order = array_column(array_column($export['items'], 'data', 'id')['orillacart-order-' . $ordered->number], 'value', 'name');
        self::assertSame(['#' . $ordered->number, 'ada@example.com', '1 × E-book'], [$order['Order'], $order['Email'], $order['Items']]);
    }

    public function testTheExportHasTheirStoreCreditGroupsCartAndWhatTheShopWroteToThem(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $ordered = $this->place(new CartOwner(null, $ada));
        $this->shop->orders->addNote($ordered->number, new AddOrderNote('Your parcel is on its way.', true), 1);
        $this->shop->orders->addNote($ordered->number, new AddOrderNote('Pays late.'), 1);
        $this->shop->giftCards->adjustStoreCredit($ada, new AdjustBalance('40', 'A gift'), 1);
        $this->shop->customerGroups->setGroupsOf($ada, new SetCustomerGroups([$this->shop->customerGroups->create(new SaveCustomerGroup('Wholesale'))->id]));
        $this->shop->cartAdding->add(new CartOwner(null, $ada), new AddToCart(20));

        $items = array_column($this->shop->personalData->export('ada@example.com', 1)['items'], 'data', 'id');

        self::assertSame('40 EUR', $items['orillacart-account-store-credit'][0]['value'] ?? null);
        self::assertSame('Wholesale', $items['orillacart-account-groups'][0]['value'] ?? null);
        self::assertSame('1', $items['orillacart-account-cart'][0]['value'] ?? null);
        $order = $items['orillacart-order-' . $ordered->number] ?? [];
        self::assertContains(['name' => 'The shop\'s note to you', 'value' => 'Your parcel is on its way.'], $order);
        self::assertNotContains('Pays late.', array_column($order, 'value'), 'the staff\'s own');
    }

    public function testAPersonTheShopHoldsOnlyAGiftCardForIsSaidToBeErasedOnce(): void
    {
        $this->shop->giftCards->issue(new IssueGiftCard('25', recipientEmail: 'eve@example.com', recipientName: 'Eve'), 1);

        self::assertTrue($this->shop->personalData->erase('eve@example.com', 1)['removed']);
        self::assertFalse($this->shop->personalData->erase('eve@example.com', 1)['removed'], 'nothing is left to erase');
    }

    public function testTheWishlistIsExportedByProductName(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $this->shop->accounts->saveWishlist($ada, [20, 999]);

        $items = array_column($this->shop->personalData->export('ada@example.com', 1)['items'], null, 'id');

        self::assertSame([['name' => 'Wishlist', 'value' => 'E-book, #999']], $items['orillacart-account-wishlist']['data'] ?? null, 'a product gone since by its number');
    }

    public function testErasingAnonymisesOrdersAndForgetsTheRest(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $ordered = $this->place(new CartOwner(null, $ada));
        $asGuest = $this->place(new CartOwner(null), 'ada@example.com');
        $grace = $this->place(new CartOwner(null), 'grace@example.com');
        $this->shop->cartAdding->add(new CartOwner(null, $ada), new AddToCart(20));

        $erased = $this->shop->personalData->erase('ada@example.com', 1);

        self::assertSame(['removed' => true, 'retained' => true, 'messages' => ['2 orders were kept for the books, with the customer\'s details erased.'], 'done' => true], $erased);
        foreach ([$ordered, $asGuest] as $placed) {
            $order = $this->shop->orders->order($placed->number);
            self::assertTrue($order->anonymised);
            self::assertTrue(OrderSummaries::summary($order)->erased, 'an add-on is told that this is nobody');
            self::assertSame(['anonymised@invalid', 'Anonymised', '', '', null, 'BG', '8'], [$order->email, $order->billing->firstName, $order->billing->street, $order->billing->phone, $order->customerId, $order->billing->country, $order->total], 'what the books need stays');
            self::assertSame('The customer\'s details were erased, as a privacy request asked.', $order->notes[\count($order->notes) - 1]->text);
        }
        self::assertSame('grace@example.com', $this->shop->orders->order($grace->number)->email, 'someone else is untouched');
        self::assertFalse(OrderSummaries::summary($this->shop->orders->order($grace->number))->erased);
        $customer = $this->shop->customers->customer($ada);
        self::assertNull($customer->billing, 'the account forgets its addresses');
        self::assertSame([], array_filter($this->shop->cartRecords->carts, static fn($cart): bool => $cart->customerId() === $ada), 'and its cart');

        self::assertSame([], $this->shop->personalData->export('ada@example.com', 1)['items']);
        self::assertSame(['removed' => false, 'retained' => false, 'messages' => [], 'done' => true], $this->shop->personalData->erase('ada@example.com', 1), 'nothing is left to erase');
    }

    public function testErasingForgetsTheirWishlist(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $this->shop->accounts->saveWishlist($ada, [20]);

        $this->shop->personalData->erase('ada@example.com', 1);

        self::assertSame([], $this->shop->accounts->wishlist($ada));
    }

    /**
     * What anybody wrote on an order goes, whoever it names and however it is spelt; what the shop noted of its own
     * work stays (design 95).
     */
    public function testErasingDeletesWhatAnybodyWroteOnTheOrderAndKeepsWhatTheShopDid(): void
    {
        $number = $this->place(new CartOwner(null))->number;
        $wrote = 'Mrs. L0velace, the lady on the hill';
        $this->shop->orders->addNote($number, new AddOrderNote($wrote . ': staff'), 7);
        $this->shop->orders->addNote($number, new AddOrderNote($wrote . ': to the customer', true), 7);
        $this->shop->orders->addNote($number, new AddOrderNote($wrote . ': an add-on'), null);
        $this->shop->editing->adjust($number, new AdjustOrderPrice('2', 'Gift wrap', reason: $wrote . ': price'), 7);
        $this->shop->orders->needsAttention($number, $wrote . ': attention');
        $this->shop->orders->attended($number, 7);
        $this->shop->orderPayments->markPaidByShop($number, $wrote . ': paid', 7);
        $this->shop->refunds->refund($number, new MakeRefund('3', reason: $wrote . ': refund'), 7);
        $this->shop->orders->changeStatus($number, new ChangeOrderStatus('completed', $wrote . ': status'), 7);
        $this->shop->orders->needsAttention($number, $wrote . ': still waiting');
        $before = $this->shop->orders->order($number);
        self::assertCount(10, array_filter($before->notes, static fn($note): bool => str_contains($note->text, $wrote)));

        $this->shop->personalData->erase('ada@example.com', 1);

        $order = $this->shop->orders->order($number);
        $texts = array_column($order->notes, 'text');
        self::assertSame([
            ...array_values(array_filter(array_column($before->notes, 'text'), static fn(string $text): bool => !str_contains($text, $wrote))),
            'The customer\'s details were erased, as a privacy request asked.',
        ], $texts);
        foreach (['Gift wrap: 2 EUR on the whole order.', 'Marked as handled.', 'Refunded 3 EUR outside the shop.', 'Status changed from processing to completed.'] as $kept) {
            self::assertContains($kept, $texts);
        }
        self::assertStringNotContainsString($wrote, (string) json_encode([$order, $this->shop->refunds->forOrder($number)], \JSON_THROW_ON_ERROR));
        self::assertNotNull($order->attention, 'it still waits for the shop');
        self::assertSame(['3', '10'], [$order->refundedTotal, $order->total]);
    }

    public function testAGiftCardMadeOutToThePersonIsInTheirExport(): void
    {
        $this->shop->giftCards->issue(new IssueGiftCard('25', recipientName: 'Ada', recipientEmail: 'ada@example.com', message: 'Happy birthday'), 1);

        $items = array_values(array_filter($this->shop->personalData->export('ada@example.com', 1)['items'], static fn(array $item): bool => $item['group'] === 'orillacart-gift-cards'));

        self::assertCount(1, $items);
        self::assertSame(['Ada', 'Happy birthday', '25 EUR'], [array_column($items[0]['data'], 'value', 'name')['For'], array_column($items[0]['data'], 'value', 'name')['Message'], array_column($items[0]['data'], 'value', 'name')['Left']]);
    }

    public function testAnEmailTypedOnAnOrderErasesNothingOfWhoseItIs(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada');
        $typed = $this->place(new CartOwner(null, $ada), 'grace@example.com');
        $this->shop->giftCards->issue(new IssueGiftCard('25', recipientName: 'Grace', recipientEmail: 'grace@example.com', message: 'Happy birthday'), 1);
        $cards = fn(): array => array_column($this->shop->personalData->export('grace@example.com', 1)['items'], 'group');

        $this->shop->personalData->erase('ada@example.com', 1);
        self::assertTrue($this->shop->orders->order($typed->number)->anonymised);
        self::assertSame(['orillacart-gift-cards'], $cards(), 'Grace asked for nothing');

        $this->shop->personalData->erase('grace@example.com', 1);
        self::assertSame([], $cards());
    }

    public function testManyOrdersAreErasedAPageAtATime(): void
    {
        for ($i = 0; $i <= PersonalData::PER_PAGE; ++$i) {
            // Paid, as a shopper holds only a few unpaid at once.
            $this->shop->orderPayments->markPaid($this->place(new CartOwner(null))->number, null);
        }

        self::assertFalse($this->shop->personalData->erase('ada@example.com', 1)['done']);
        self::assertTrue($this->shop->personalData->erase('ada@example.com', 2)['done']);
        self::assertSame([], $this->shop->personalData->export('ada@example.com', 1)['items']);
    }

    private function place(CartOwner $owner, string $email = 'ada@example.com'): PlacedOrderView
    {
        $result = $this->shop->cartAdding->add($owner, new AddToCart(20));

        return $this->shop->placement->placeOrder(new CartOwner($result->newToken ?? $owner->token, $owner->customerId), new PlaceOrder($email, $this->address, payment: 'bank_transfer', rememberAddresses: true));
    }
}
