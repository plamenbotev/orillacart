<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Cart;

use OrillaCart\Cart\Application\Dto\AbandonedCartView;
use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Application\Dto\CheckoutContact;
use OrillaCart\Cart\Domain\Event\LeftCartOrdered;
use OrillaCart\Cart\Infrastructure\Events\ForgetDeletedCustomers;
use OrillaCart\Cart\Infrastructure\Events\RecoverPaidCarts;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Customers\Domain\Event\CustomerErased;
use OrillaCart\Customers\Domain\Event\PersonErased;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Notifications\Domain\EmailSettings;
use OrillaCart\Ordering\Domain\Event\OrderPaid;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ShownRights;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use PHPUnit\Framework\TestCase;

final class AbandonedCartsTest extends TestCase
{
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'Desk lamp');
        $this->shop->products->save(20, new SaveProduct('40', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $recovering = new RecoverPaidCarts($this->shop->abandonedCarts, $this->shop->orderRecords);
        $this->shop->events->addListener(OrderPaid::class, $recovering->paid(...));
        $this->shop->events->addListener(LeftCartOrdered::class, $recovering->ordered(...));
    }

    public function testAVisitorWhoAskedIsRemindedOnceAndTheLinkBringsTheCartBack(): void
    {
        $owner = $this->atCheckout('Ada@Example.com', true);
        $this->shop->clock->modify('+3 hours');
        self::assertSame(0, $this->shop->cartReminders->run(), 'not left long enough');

        $this->shop->clock->modify('+2 hours');
        self::assertSame(1, $this->shop->cartReminders->run());
        self::assertSame(0, $this->shop->cartReminders->run(), 'counted once');
        self::assertSame(['ada@example.com: [Lamp Shop] Your cart is waiting for you'], $this->shop->mail->summary());
        $html = $this->shop->mail->emails[0]->html;
        self::assertStringContainsString('Desk lamp', $html);
        self::assertSame(1, preg_match('#href="https://shop\.test/cart/\?orillacart_cart_link=([a-f0-9]{64})"#', $html, $link));

        // Opened on another browser: the cart is there, and the old cookie no longer reaches it.
        $token = $this->shop->cartJoins->recover($link[1]);
        self::assertNotNull($token);
        self::assertSame(1, $this->shop->cartReads->cart(new CartOwner($token))->cart->items);
        self::assertSame(0, $this->shop->cartReads->cart($owner)->cart->items);
        self::assertNull($this->shop->cartJoins->recover($link[1]), 'the link works once: passed on, it does not let the sender back in');

        $order = $this->shop->placement->placeOrder(new CartOwner($token), new PlaceOrder('ada@example.com', $this->address(), payment: 'bank_transfer'));
        [$from, $until] = $this->today();
        $report = $this->shop->abandonedCarts->report($from, $until, 'EUR', 10);
        self::assertSame(['abandoned' => 1, 'value' => '40', 'reminded' => 1, 'recovered' => 0, 'recovered_value' => '0', 'recovered_after_reminder' => 0], $report['totals'], 'ordered, not paid yet: nothing won back so far');

        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        $report = $this->shop->abandonedCarts->report($from, $until, 'EUR', 10);
        self::assertSame(['abandoned' => 1, 'value' => '40', 'reminded' => 1, 'recovered' => 1, 'recovered_value' => (string) Money::of($order->total), 'recovered_after_reminder' => 1], $report['totals'], 'recovered once its money came');
        self::assertSame($order->number, $report['latest'][0]->orderId);
        self::assertSame('ada@example.com', $report['latest'][0]->email);
        self::assertNull($this->shop->cartJoins->recover($link[1]), 'the cart was ordered: the link is done');
    }

    public function testAReminderGoesOnceThoughTwoWorkersSendItAndOneTheMailSystemRefusedIsTriedAgain(): void
    {
        $this->atCheckout('ada@example.com', true);
        $this->shop->clock->modify('+5 hours');
        $this->shop->mail->accepts = false;
        $this->shop->cartReminders->run();
        [$from, $until] = $this->today();
        $id = $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['latest'][0]->id;
        self::assertSame([], $this->shop->mail->summary());

        $this->shop->mail->accepts = true;
        $this->shop->cartReminders->send($id);
        $this->shop->cartReminders->send($id);
        self::assertSame(['ada@example.com: [Lamp Shop] Your cart is waiting for you'], $this->shop->mail->summary(), 'refused, then sent once');
    }

    public function testAVisitorWhoDidNotAskIsCountedButNotWrittenTo(): void
    {
        $this->atCheckout('grace@example.com', false);
        $this->shop->clock->modify('+5 hours');

        self::assertSame(0, $this->shop->cartReminders->run());
        self::assertSame([], $this->shop->mail->summary());
        [$from, $until] = $this->today();
        $report = $this->shop->abandonedCarts->report($from, $until, 'EUR', 10);
        self::assertSame(1, $report['totals']['abandoned']);
        self::assertNull($report['latest'][0]->email, 'the email is not kept without the ask');
    }

    public function testTheReminderLinkKeepsAFilledCartInTheBrowserAndAddsTheRemindedItems(): void
    {
        $this->atCheckout('ada@example.com', true);
        $this->shop->clock->modify('+5 hours');
        self::assertSame(1, $this->shop->cartReminders->run());
        self::assertSame(1, preg_match('#orillacart_cart_link=([a-f0-9]{64})#', $this->shop->mail->emails[0]->html, $link));

        // This browser has a cart of its own, filled since.
        $here = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20, quantity: 2))->newToken);
        $token = $this->shop->cartJoins->recover($link[1], $here);
        self::assertNotNull($token);
        self::assertSame(3, $this->shop->cartReads->cart(new CartOwner($token))->cart->items, 'its two, and the reminded one');
        self::assertNull($this->shop->cartJoins->recover($link[1], $here), 'the link works once');

        $order = $this->shop->placement->placeOrder(new CartOwner($token), new PlaceOrder('ada@example.com', $this->address(), payment: 'bank_transfer'));
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);
        [$from, $until] = $this->today();
        self::assertSame(1, $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['totals']['recovered'], 'the reminded cart counts as won back');
    }

    public function testTheReminderCapCountsCartsNotTheTimesACartComesBackToCheckout(): void
    {
        $asked = [];
        $cap = static function (string $email) use (&$asked): bool {
            $asked[] = $email;

            return \count($asked) <= 3;
        };
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
        foreach (range(1, 5) as $visit) {
            $this->shop->cartContacts->atCheckout($owner, new CheckoutContact('Ada@Example.com', true), null, $cap);
        }
        self::assertSame(['ada@example.com'], $asked, 'one cart, counted once however often its checkout is opened');
        $this->shop->clock->modify('+8 hours');
        self::assertSame(1, $this->shop->cartReminders->run(), 'and it is reminded');

        foreach (range(1, 3) as $cart) {
            $other = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(20))->newToken);
            $this->shop->cartContacts->atCheckout($other, new CheckoutContact('ada@example.com', true), null, $cap);
        }
        self::assertCount(4, $asked);
        $this->shop->clock->modify('+8 hours');
        self::assertSame(2, $this->shop->cartReminders->run(), 'the fourth cart of the day is past the cap');
    }

    public function testACartChangedOrBackAtCheckoutWaitsAgain(): void
    {
        $owner = $this->atCheckout('ada@example.com', true);
        $this->shop->clock->modify('+3 hours');
        $this->shop->cartContacts->atCheckout($owner, new CheckoutContact('ada@example.com', true), null);
        $this->shop->clock->modify('+3 hours');

        self::assertSame(0, $this->shop->cartReminders->run());
        $this->shop->clock->modify('+2 hours');
        self::assertSame(1, $this->shop->cartReminders->run());
    }

    public function testTheReminderOffersTheShopsCouponWhileItCanBeUsed(): void
    {
        $this->shop->coupons->create(new SaveCoupon('COMEBACK', 'percent', '10', '10 % off'));
        $this->shop->emailSettings->save(new EmailSettings(cartReminderCoupon: 'comeback'));
        $this->atCheckout('ada@example.com', true);
        $this->shop->clock->modify('+5 hours');
        $this->shop->cartReminders->run();

        $html = $this->shop->mail->emails[0]->html;
        self::assertStringContainsString('Use the code COMEBACK at checkout.', $html);
        self::assertStringContainsString('&amp;orillacart_coupon=COMEBACK"', $html);

        $this->shop->emailSettings->save(new EmailSettings(cartReminderCoupon: 'GONE'));
        $this->atCheckout('grace@example.com', true);
        $this->shop->clock->modify('+5 hours');
        $this->shop->cartReminders->run();
        self::assertStringNotContainsString('Use the code', $this->shop->mail->emails[1]->html);
    }

    public function testACustomersReminderLeadsThroughTheLoginAndTheShopCanTurnItOff(): void
    {
        $this->atCheckout('ada@example.com', true, 7);
        $this->shop->clock->modify('+5 hours');
        $this->shop->cartReminders->run();
        self::assertStringContainsString('href="https://shop.test/wp-login.php?redirect_to=https%3A%2F%2Fshop.test%2Fcart%2F"', $this->shop->mail->emails[0]->html);

        $this->shop->emailSettings->save(new EmailSettings(disabled: [EmailKind::CartReminder]));
        $this->atCheckout('grace@example.com', true);
        $this->shop->clock->modify('+5 hours');
        self::assertSame(0, $this->shop->cartReminders->run());
        self::assertCount(1, $this->shop->mail->emails);
        [$from, $until] = $this->today();
        self::assertSame(2, $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['totals']['abandoned'], 'counted all the same');
    }

    /** PLAN 1153: a customer made to try the shop out (design 62) is not counted, and a test order wins nothing back. */
    public function testTestCustomersLeaveNoCartCountedAndATestOrderRecoversNone(): void
    {
        $tester = $this->shop->accounts->add('tester@example.com');
        $this->shop->accounts->markTest($tester);
        $this->atCheckout('tester@example.com', true, $tester);
        $customer = $this->shop->accounts->add('ada@example.com');
        $ada = $this->atCheckout('ada@example.com', false, $customer);
        $this->shop->clock->modify('+5 hours');

        self::assertSame(0, $this->shop->cartReminders->run(), 'the tester is not reminded');
        [$from, $until] = $this->today();
        self::assertSame(1, $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['totals']['abandoned'], 'only the real customer\'s cart counts');

        // Ada's account is made a tester's after her cart was counted: her order is a test order, and wins nothing back.
        $this->shop->accounts->markTest($customer);
        $order = $this->shop->placement->placeOrder($ada, new PlaceOrder('ada@example.com', $this->address(), payment: 'bank_transfer'));
        self::assertTrue($this->shop->orders->order($order->number)->test, 'a test order');
        $this->shop->orderPayments->markPaidByShop($order->number, '', 7);

        self::assertSame(0, $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['totals']['recovered']);
    }

    public function testStaffWhoMayNotLookAtCustomersSeeTheCartsWithoutWhoseTheyWere(): void
    {
        $this->atCheckout('ada@example.com', true);
        $this->shop->emailSettings->save(new EmailSettings(disabled: [EmailKind::CartReminder]));
        $this->shop->clock->modify('+5 hours');
        $this->shop->cartReminders->run();
        [$from, $until] = $this->today();

        $this->shop->staff->capabilities = [Capability::VIEW_REPORTS];
        $latest = $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['latest'];
        self::assertCount(1, $latest, 'the cart is in the report');
        self::assertNull($latest[0]->email, 'an email address is a person\'s: for those who may look at customers (design 78)');
        self::assertSame([], ShownRights::of($latest), 'and the answer needs no right the reports do not have');

        $this->shop->staff->capabilities = [Capability::VIEW_REPORTS, Capability::VIEW_CUSTOMERS];
        $latest = $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['latest'];
        self::assertSame('ada@example.com', $latest[0]->email);
        self::assertSame([Capability::VIEW_CUSTOMERS], ShownRights::of($latest), 'the address needs the customers\' right wherever it is shown');
    }

    public function testTheEmailIsForgottenWithThePersonAndWithTheCart(): void
    {
        $this->atCheckout('ada@example.com', true);
        $this->atCheckout('grace@example.com', true);
        $this->shop->emailSettings->save(new EmailSettings(disabled: [EmailKind::CartReminder]));
        $this->shop->clock->modify('+5 hours');
        $this->shop->cartReminders->run();

        $this->shop->events->dispatch(new PersonErased('ADA@example.com'));
        [$from, $until] = $this->today();
        $emails = array_map(static fn(AbandonedCartView $left): ?string => $left->email, $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['latest']);
        sort($emails);
        self::assertSame([null, 'grace@example.com'], $emails);
        foreach ($this->shop->cartRecords->carts as $cart) {
            self::assertNotSame('ada@example.com', $cart->contactEmail());
        }

        $this->shop->clock->modify('+31 days');
        self::assertSame(1, $this->shop->abandonedCarts->forgetOld());
    }

    public function testACartLeftForgetsTheAccountOfAnErasedCustomer(): void
    {
        $this->shop->events->addListener(CustomerErased::class, new ForgetDeletedCustomers($this->shop->cartRecords, $this->shop->abandonedCarts, $this->shop->uploads)->erased(...));
        $this->atCheckout('ada@example.com', true, 7);
        $this->shop->clock->modify('+5 hours');
        $this->shop->cartReminders->run();
        [$from, $until] = $this->today();
        self::assertSame(7, $this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['latest'][0]->customerId);

        $this->shop->transactions->run(fn() => $this->shop->events->dispatch(new CustomerErased(7)));

        self::assertNull($this->shop->abandonedCarts->report($from, $until, 'EUR', 10)['latest'][0]->customerId);
    }

    private function atCheckout(string $email, bool $remind, ?int $customerId = null): CartOwner
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null, $customerId), new AddToCart(20))->newToken, $customerId);
        $this->shop->cartContacts->atCheckout($owner, new CheckoutContact($email, $remind), 'de_DE');

        return $owner;
    }

    private function address(): AddressData
    {
        return new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000');
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable} */
    private function today(): array
    {
        return [new \DateTimeImmutable('2026-10-17 00:00 UTC'), new \DateTimeImmutable('2026-10-19 00:00 UTC')];
    }
}
