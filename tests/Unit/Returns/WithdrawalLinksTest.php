<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Returns;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\UploadDownload;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\AnswerWithdrawal;
use OrillaCart\Returns\Application\Dto\ConfirmWithdrawal;
use OrillaCart\Returns\Application\Dto\OpenWithdrawal;
use OrillaCart\Returns\Application\Dto\ReturnItem;
use OrillaCart\Returns\Application\Dto\SendWithdrawal;
use OrillaCart\Returns\Application\WithdrawalHandles;
use OrillaCart\Settings\Application\Dto\UpdateLegalSettings;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\NotFound;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

/**
 * The withdrawal function as anyone reaches it: declared by the order's number and email in one step, and answered the
 * same whatever they are; only the order's customer, or the link mailed to its address, sees the items.
 */
final class WithdrawalLinksTest extends TestCase
{
    private TestShop $shop;
    private int $order;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, 'BG', returnDays: 30));
        $this->shop->content->add(10, 'Lamp');
        $this->shop->products->save(10, new SaveProduct('30', 'virtual', stockMode: 'always_available'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10, quantity: 2))->newToken);
        $this->order = $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'))->number;
        $this->shop->orderPayments->markPaid($this->order, null);
        $this->shop->jobs->runAll();
        $this->shop->mail->emails = [];
    }

    public function testAWithdrawalFromTheWholeOrderIsFiledAndConfirmedWithoutALink(): void
    {
        $sentAt = $this->shop->clock->now()->format(\DATE_ATOM);
        $sent = $this->shop->withdrawals->declare(new SendWithdrawal($this->order, 'ADA@example.com', 'Ada Lovelace'));
        self::assertSame($sentAt, $sent->declaredAt);
        $this->shop->jobs->runAll();

        $filed = $this->shop->returns->forOrder($this->order)->returns;
        self::assertCount(1, $filed);
        self::assertSame('withdrawal', $filed[0]->reason);
        self::assertSame('missing', $filed[0]->proof, 'the number and email prove nobody');
        self::assertStringContainsString('Not confirmed by email', (string) $this->shop->orders->order($this->order)->attention);
        self::assertSame($sentAt, $filed[0]->requestedAt, 'in time by when it was sent');
        $mail = $this->shop->mail->ofKind('withdrawal_received');
        self::assertSame(['ada@example.com'], array_map(static fn(Email $email): string => $email->to, $mail));
        self::assertStringContainsString('2 × Lamp', $mail[0]->html);
        self::assertStringContainsString('12:00:00', $mail[0]->html, 'the date and time it was sent');
        self::assertStringNotContainsString('Items chosen on', $mail[0]->html);
    }

    #[TestWith([null])]
    #[TestWith(['the guide'])]
    public function testTheDeclarationPrecedesTheDownloadEvenWhenFiledLater(?string $part): void
    {
        $this->shop->legal->update(new UpdateLegalSettings(askDownloadsNow: true));
        $this->shop->downloadFiles->add(10, new UploadDownload(TemporaryPrivateFiles::upload('the guide'), 'guide.pdf'));
        $number = $this->anotherOrder();
        $this->shop->orderPayments->markPaid($number, null);
        $this->shop->jobs->runAll();
        $order = $this->shop->orders->order($number);
        self::assertTrue($order->downloadsNow);
        $sent = $this->shop->withdrawals->declare(new SendWithdrawal($number, 'ada@example.com', 'Ada Lovelace', $part));
        $this->shop->clock->modify('+1 minute');
        $this->shop->downloads->open(substr($order->downloads[0]->url, -64));
        $this->shop->clock->modify('+1 minute');
        $this->shop->jobs->runAll();
        if ($part !== null) {
            $mail = $this->shop->mail->ofKind('withdrawal_link')[0];
            self::assertSame(1, preg_match('/orillacart_withdrawal=([0-9.a-f%]+)/', $mail->html, $link));
            $this->shop->clock->modify('+1 day');
            $this->shop->withdrawals->withdraw(new ConfirmWithdrawal(rawurldecode($link[1]), 'Ada', 'ada@example.com', [new ReturnItem(0, 1)]));
        }
        $this->shop->jobs->runAll();
        $filed = $this->shop->returns->forOrder($number)->returns[0];
        self::assertSame($sent->declaredAt, $filed->requestedAt);
        self::assertSame(1, $filed->items[0]->downloads);
        self::assertFalse($filed->items[0]->withdrawalLost);
        self::assertFalse($filed->items[0]->downloadTimingUnknown);
    }

    public function testAWithdrawalFromPartIsConfirmedAtOnceAndItsLinkNamesTheItemsLater(): void
    {
        $declared = $this->shop->clock->now();
        $this->shop->withdrawals->declare(new SendWithdrawal($this->order, 'ada@example.com', 'Ada Lovelace', 'one of the lamps'));
        $this->shop->jobs->runAll();

        $order = $this->shop->orders->order($this->order);
        self::assertStringContainsString('one of the lamps', (string) $order->attention, 'the shop knows, whether or not the link is followed');
        self::assertStringContainsString('Not confirmed by email', (string) $order->attention);
        $sent = $this->shop->mail->ofKind('withdrawal_link');
        self::assertSame(['ada@example.com'], array_map(static fn(Email $email): string => $email->to, $sent));
        foreach (['We received your withdrawal', 'one of the lamps', 'Ada Lovelace', $declared->format('H:i:s')] as $said) {
            self::assertStringContainsString($said, $sent[0]->html);
        }
        self::assertSame(1, preg_match('/orillacart_withdrawal=([0-9.a-f%]+)/', $sent[0]->html, $link));
        $token = rawurldecode($link[1]);

        $this->shop->clock->modify('+2 days');
        self::assertSame([['line' => 0, 'name' => 'Lamp', 'quantity' => 2]], $this->shop->withdrawals->withdrawable(new OpenWithdrawal($token))->lines);
        $withdrawn = $this->shop->withdrawals->withdraw(new ConfirmWithdrawal($token, 'Ada Lovelace', 'ada@example.com', [new ReturnItem(0, 1)]));
        self::assertSame($declared->format(\DATE_ATOM), $withdrawn->declaredAt, 'declared when it was sent, not when the link was followed');
        self::assertSame($this->shop->clock->now()->format(\DATE_ATOM), $withdrawn->itemsNamedAt);
        self::assertNull($this->shop->returns->forOrder($this->order)->returns[0]->proof, 'the link shows they read the order\'s mail');
        $this->shop->jobs->runAll();
        self::assertStringContainsString('Items chosen on', $this->shop->mail->ofKind('withdrawal_received')[0]->html);
        self::assertSame([['line' => 0, 'name' => 'Lamp', 'quantity' => 1]], $this->shop->withdrawals->withdrawable(new OpenWithdrawal($token))->lines, 'the link works while items are left');
    }

    #[DataProvider('answers')]
    public function testTheAcknowledgementAsksWhetherItWasThemAndTheAnswerIsForTheShopAlone(bool $mine, string $proof, string $said): void
    {
        $this->shop->withdrawals->declare(new SendWithdrawal($this->order, 'ada@example.com', 'Ada'));
        $this->shop->jobs->runAll();
        self::assertSame(1, preg_match('/orillacart_withdrawal=([0-9.a-f%]+)/', $this->shop->mail->ofKind('withdrawal_received')[0]->html, $link));
        $token = rawurldecode($link[1]);
        $opened = $this->shop->withdrawals->withdrawable(new OpenWithdrawal($token));
        self::assertSame([[['name' => 'Lamp', 'quantity' => 2]], 'missing'], [$opened->filed, $opened->proof], 'opening the link answers nothing: mail scanners open links');

        $this->shop->withdrawals->answer(new AnswerWithdrawal($token, $mine));
        $this->shop->withdrawals->answer(new AnswerWithdrawal($token, $mine));

        $return = $this->shop->returns->forOrder($this->order)->returns[0];
        self::assertSame([$proof, 'requested'], [$return->proof, $return->status], 'the withdrawal stands as it was');
        $notes = array_filter($this->shop->orders->order($this->order)->notes, static fn($note): bool => str_contains($note->text, $said));
        self::assertCount(1, $notes, 'told once');
    }

    /** @return iterable<string, array{bool, string, string}> */
    public static function answers(): iterable
    {
        yield 'theirs' => [true, 'given', 'confirmed by email that the withdrawal'];
        yield 'not theirs' => [false, 'denied', 'says they did not send the withdrawal'];
    }

    public function testADeclarationWithoutAnOpenOrderIsAnsweredTheSameAndToldToBothSides(): void
    {
        $unpaid = $this->anotherOrder();
        $this->shop->orders->changeStatus($unpaid, new ChangeOrderStatus('cancelled'), 7);
        $this->shop->jobs->runAll();

        foreach ([[$this->order, 'eve@example.com', null], [987654, 'ada@example.com', 'my secret words'], [$unpaid, 'ada@example.com', null]] as [$number, $email, $part]) {
            $this->shop->mail->emails = [];
            $sent = $this->shop->withdrawals->declare(new SendWithdrawal($number, $email, 'Typed Name', $part));
            self::assertSame([$number, 'Typed Name', $email, $part], [$sent->number, $sent->name, $sent->confirmationEmail, $sent->part]);
            $this->shop->jobs->runAll();

            $told = $this->shop->mail->ofKind('withdrawal_not_found');
            self::assertSame([$email], array_map(static fn(Email $mail): string => $mail->to, $told));
            self::assertStringNotContainsString('Typed Name', $told[0]->html, 'anyone can type any address: it repeats no words typed');
            self::assertStringNotContainsString('my secret words', $told[0]->html);
            $shop = $this->shop->mail->ofKind('withdrawal_unmatched');
            self::assertCount(1, $shop);
            self::assertStringContainsString('Typed Name', $shop[0]->html);
            self::assertStringContainsString($part ?? 'The whole order', $shop[0]->html);
            self::assertSame($email, $shop[0]->replyTo);
            self::assertCount(2, $this->shop->mail->emails, 'nobody else hears of it');
        }
        self::assertSame([], $this->shop->returns->forOrder($this->order)->returns);
    }

    public function testTheAnswerToADeclarationWithoutAnOrderIsInTheLanguageItWasMadeIn(): void
    {
        $this->shop->languages->locale = 'de_DE';
        $this->shop->languages->switched = [];
        $this->shop->withdrawals->declare(new SendWithdrawal(987654, 'ada@example.com', 'Ada'));
        $this->shop->jobs->runAll();

        self::assertSame([null, 'de_DE'], $this->shop->languages->switched, 'the shop\'s copy in the site\'s');
    }

    public function testAnAddressThatHadItsEmailsForTheDayStillWithdraws(): void
    {
        $this->shop->withdrawals->declare(new SendWithdrawal($this->order, 'ada@example.com', 'Ada', 'one lamp'), mayMail: false);
        $this->shop->withdrawals->declare(new SendWithdrawal(987654, 'ada@example.com', 'Ada'), mayMail: false);
        $this->shop->jobs->runAll();

        self::assertStringContainsString('one lamp', (string) $this->shop->orders->order($this->order)->attention);
        self::assertSame([], $this->shop->mail->ofKind('withdrawal_link'));
        self::assertSame([], $this->shop->mail->ofKind('withdrawal_not_found'));
        self::assertCount(1, $this->shop->mail->ofKind('withdrawal_unmatched'));
    }

    public function testAnAcknowledgementTheMailSystemRefusedIsSentAgain(): void
    {
        $this->shop->mail->accepts = false;
        $this->shop->withdrawals->declare(new SendWithdrawal($this->order, 'ada@example.com', 'Ada'));
        $this->shop->jobs->runAll();
        self::assertSame([], $this->shop->mail->ofKind('withdrawal_received'));

        $this->shop->mail->accepts = true;
        $this->shop->clock->modify('+1 hour');
        $this->shop->jobs->runAll();
        self::assertCount(1, $this->shop->mail->ofKind('withdrawal_received'));
    }

    public function testOnlyTheOrdersOwnCustomerGetsATokenWithoutALink(): void
    {
        self::assertNull($this->shop->withdrawals->tokenFor(7, $this->order), 'a guest\'s order is no customer\'s');
        self::assertSame([], $this->shop->withdrawals->ordersOf(7));
        $this->shop->orders->giveTo($this->order, 7);
        $cancelled = $this->anotherOrder();
        $this->shop->orders->giveTo($cancelled, 7);
        $this->shop->orders->changeStatus($cancelled, new ChangeOrderStatus('cancelled'), 7);

        self::assertSame([$this->order], array_column($this->shop->withdrawals->ordersOf(7), 'number'), 'a closed order is not offered');
        self::assertNull($this->shop->withdrawals->tokenFor(8, $this->order));
        $token = $this->shop->withdrawals->tokenFor(7, $this->order);
        self::assertNotNull($token);
        $withdrawn = $this->shop->withdrawals->withdraw(new ConfirmWithdrawal($token, 'Ada', 'ada@example.com'));
        self::assertNull($withdrawn->itemsNamedAt, 'declared and named in one step');
    }

    #[DataProvider('typed')]
    public function testWhatIsRepeatedInAnEmailHoldsNoLinks(string $typed, bool $taken): void
    {
        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();

        self::assertCount($taken ? 0 : 2, $validator->validate(new SendWithdrawal(1, 'ada@example.com', $typed, $typed)), $typed);
    }

    /** @return iterable<array{string, bool}> */
    public static function typed(): iterable
    {
        foreach (["Ada O'Neil-Šimůnek", 'J.R.R. Tolkien', "2 × lamp, 2.5 m (blue)\nand 1 shade: M/L", '李小龍', 'Lamp™ no. 5 & bulb'] as $plain) {
            yield [$plain, true];
        }
        foreach (['evil.com', 'see https://evil.example', 'mail me@evil', '<b>x</b>', '//evil', 'www.evil.example'] as $linked) {
            yield [$linked, false];
        }
    }

    private function anotherOrder(): int
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart(10))->newToken);
        $files = $this->shop->checkoutSummary->summary($owner, new CheckoutDetails())->downloads;

        return $this->shop->placement->placeOrder($owner, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer', downloadsNow: $files))->number;
    }

    public function testAPagesHandleStandsForTheTokenTheBrowserKeepsForThatOrder(): void
    {
        $token = $this->shop->withdrawals->token($this->order, 'ada@example.com', $this->shop->clock->now()->getTimestamp());
        $handle = WithdrawalHandles::of($token);

        self::assertSame("kept-{$this->order}", $handle);
        self::assertSame($token, WithdrawalHandles::token($handle, $token));
        self::assertNull(WithdrawalHandles::token($handle, null), 'kept no longer');
        self::assertNull(WithdrawalHandles::token('kept-' . ($this->order + 1), $token), 'another order\'s link was opened since');
        self::assertSame($token, WithdrawalHandles::token($token, null), 'a token is itself');
        self::assertNull(WithdrawalHandles::of('kept'));
        self::assertSame($handle, WithdrawalHandles::ofOrder($this->order));
    }

    public function testALinkOpensOnlyItsOwnOrderAndNotForever(): void
    {
        $token = $this->shop->withdrawals->token($this->order, 'ada@example.com', $this->shop->clock->now()->getTimestamp());
        [$number, $at, $signature] = explode('.', $token) + ['', '', ''];
        $forgeries = ["{$number}.{$at}." . str_repeat('0', 32), ((int) $number + 1) . ".{$at}.{$signature}", "{$number}." . ((int) $at - 1) . ".{$signature}", 'nonsense'];
        foreach ($forgeries as $forged) {
            try {
                $this->shop->withdrawals->withdrawable(new OpenWithdrawal($forged));
                self::fail('a forged link opened an order');
            } catch (NotFound $e) {
                self::assertSame('orillacart_withdrawal_link_invalid', $e->errorCode);
            }
        }
        $this->shop->clock->modify('+8 days');
        $this->expectException(NotFound::class);
        $this->shop->withdrawals->withdrawable(new OpenWithdrawal($token));
    }
}
