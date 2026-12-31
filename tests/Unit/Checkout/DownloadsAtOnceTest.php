<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Checkout;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\UploadDownload;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Returns\Application\Dto\DeclareWithdrawal;
use OrillaCart\Returns\Application\Dto\ReturnedItemView;
use OrillaCart\Settings\Application\Dto\UpdateLegalSettings;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;
use PHPUnit\Framework\TestCase;

/**
 * Directive 2011/83/EU, Article 16(m): the right to withdraw from a download ends only when the consumer asked for it
 * at once, accepted losing the right, had that confirmed, and then started it.
 */
final class DownloadsAtOnceTest extends TestCase
{
    private const int GUIDE = 20;
    private const int COURSE = 21;

    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(self::GUIDE, 'Guide');
        $this->shop->products->save(self::GUIDE, new SaveProduct('8', 'virtual'));
        $this->shop->downloadFiles->add(self::GUIDE, new UploadDownload(TemporaryPrivateFiles::upload('the guide'), 'guide.pdf'));
        $this->shop->content->add(self::COURSE, 'Course');
        $this->shop->products->save(self::COURSE, new SaveProduct('50', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->shop->legal->update(new UpdateLegalSettings(askDownloadsNow: true));
    }

    public function testAnOrderWithDownloadsNeedsTheCustomersWordAndKeepsAndConfirmsIt(): void
    {
        $cart = $this->cart(self::GUIDE);
        self::assertCount(1, $this->shop->checkoutSummary->summary($cart, new CheckoutDetails())->downloads);
        try {
            $this->place($cart, false);
            self::fail('ordered without the word');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_downloads_not_accepted', $e->errorCode);
        }
        $order = $this->shop->orders->order($this->place($cart, true));

        self::assertTrue($order->downloadsNow);
        self::assertNotEmpty(array_filter($order->notes, static fn($note): bool => str_contains($note->text, 'asked for the downloads at once')));
        $this->shop->jobs->runAll();
        self::assertStringContainsString('you lose the right to withdraw from a download once you start it', $this->shop->mail->ofKind('order_received')[0]->html, 'confirmed on a durable medium');
    }

    public function testTheWordHoldsOnlyForTheFilesItWasGivenFor(): void
    {
        $asked = $this->asked($this->cart(self::GUIDE));
        $this->shop->downloadFiles->add(self::COURSE, new UploadDownload(TemporaryPrivateFiles::upload('the course'), 'course.pdf'));
        $swapped = $this->cart(self::COURSE);
        try {
            $this->placeFor($swapped, $asked);
            self::fail('ordered on the word given for another file');
        } catch (CheckoutRuleViolation $e) {
            self::assertSame('orillacart_downloads_not_accepted', $e->errorCode);
        }

        $both = [...$asked, ...$this->asked($swapped)];
        self::assertTrue($this->shop->orders->order($this->placeFor($swapped, $both))->downloadsNow, 'one of two left the cart: the word for the other stands');
    }

    public function testNothingIsAskedOfAnOrderWithoutDownloadsOrWhereTheShopDoesNotAsk(): void
    {
        self::assertSame([], $this->shop->checkoutSummary->summary($this->cart(self::COURSE), new CheckoutDetails())->downloads);
        self::assertFalse($this->shop->orders->order($this->place($this->cart(self::COURSE), true))->downloadsNow, 'nothing it could be about');

        $this->shop->legal->update(new UpdateLegalSettings());
        self::assertFalse($this->shop->orders->order($this->place($this->cart(self::GUIDE), true))->downloadsNow, 'the shop showed no such words');
    }

    public function testTheRightIsLostOnlyOnceADownloadAgreedToWasStarted(): void
    {
        $agreed = $this->place($this->cart(self::GUIDE), true);
        self::assertSame([0, false], $this->withdrawn($agreed, false), 'not started');
        $started = $this->place($this->cart(self::GUIDE), true);
        self::assertSame([1, true], $this->withdrawn($started, true));

        $this->shop->legal->update(new UpdateLegalSettings());
        $unasked = $this->place($this->cart(self::GUIDE), false);
        self::assertSame([1, false], $this->withdrawn($unasked, true), 'downloaded, but never agreed');
    }

    public function testTheFirstDownloadAfterWithdrawalDoesNotChangeTheAdvice(): void
    {
        $number = $this->place($this->cart(self::GUIDE), true);
        self::assertSame([0, false], $this->withdrawn($number, false));
        $this->shop->clock->modify('+1 minute');
        $this->download($number);

        $item = $this->shop->returns->forOrder($number)->returns[0]->items[0];
        self::assertSame(1, $item->downloads);
        self::assertFalse($item->withdrawalLost);
        self::assertFalse($item->downloadTimingUnknown);
    }

    public function testDownloadingAgainDoesNotHideTheDownloadBeforeWithdrawal(): void
    {
        $number = $this->place($this->cart(self::GUIDE), true);
        self::assertSame([1, true], $this->withdrawn($number, true));
        $this->shop->clock->modify('+1 minute');
        $this->download($number);

        $item = $this->shop->returns->forOrder($number)->returns[0]->items[0];
        self::assertSame(2, $item->downloads);
        self::assertTrue($item->withdrawalLost);
    }

    public function testTheSameSecondNeedsReviewEvenAfterAnotherDownload(): void
    {
        $number = $this->place($this->cart(self::GUIDE), true);
        self::assertSame([0, false], $this->withdrawn($number, false));
        $this->download($number);
        $this->shop->clock->modify('+1 day');
        $this->download($number);
        $item = $this->shop->returns->forOrder($number)->returns[0]->items[0];
        self::assertTrue($item->downloadTimingUnknown);
        self::assertFalse($item->withdrawalLost);
    }

    public function testOnlyFilesOfTheSameUnshippedItemCount(): void
    {
        $this->shop->content->add(22, 'Book');
        $this->shop->products->save(22, new SaveProduct('10', weight: '1', stockMode: 'always_available'));
        $rate = $this->shop->carriers->create(new SaveCarrier('Post', rates: [new SaveShippingRate('Anywhere', '5')]))->rates[0]->id;
        $cart = $this->cart(self::GUIDE);
        foreach ([self::COURSE, 22] as $product) {
            $this->shop->downloadFiles->add($product, new UploadDownload(TemporaryPrivateFiles::upload('extra'), 'extra.pdf'));
            $this->shop->cartAdding->add($cart, new AddToCart($product));
        }
        $number = $this->placeFor($cart, $this->asked($cart), "rate:{$rate}");
        $this->shop->orderPayments->markPaidByShop($number, '', 1);
        foreach ($this->shop->orders->order($number)->downloads as $file) {
            if ($file->product !== 'Guide') {
                $this->shop->downloads->open(substr($file->url, -64));
            }
        }
        $this->shop->clock->modify('+1 minute');
        $this->shop->returns->withdraw(new DeclareWithdrawal($number, 'ada@example.com', 'Ada', 'ada@example.com'));
        $items = array_column($this->shop->returns->forOrder($number)->returns[0]->items, null, 'name');
        self::assertFalse($items['Guide']->withdrawalLost);
        self::assertTrue($items['Course']->withdrawalLost);
        self::assertSame(1, $items['Book']->downloads);
        self::assertFalse($items['Book']->withdrawalLost);
    }

    public function testTheFirstStartGoesWithTheCustomersData(): void
    {
        $number = $this->place($this->cart(self::GUIDE), true);
        $this->shop->orderPayments->markPaidByShop($number, '', 1);
        $first = $this->shop->clock->now();
        $this->download($number);
        $this->shop->clock->modify('+1 day');
        $this->download($number);
        $data = $this->shop->orderCustomers->exportPage('ada@example.com', null, 1, 10)[0]['data'];
        self::assertSame($first->format(\DATE_ATOM), array_column($data, 'value', 'name')['First download of guide.pdf']);
        self::assertSame([], $this->shop->orders->anonymise($number, null)->downloads);
    }

    private function download(int $number): void
    {
        $this->shop->downloads->open(substr($this->shop->orders->order($number)->downloads[0]->url, -64));
    }

    /** @return array{int|null, bool} how often it was downloaded, and whether the right is lost, as the shop sees it */
    private function withdrawn(int $number, bool $download): array
    {
        $this->shop->orderPayments->markPaidByShop($number, '', 1);
        if ($download) {
            $this->download($number);
            $this->shop->clock->modify('+1 minute');
        }
        $this->shop->returns->withdraw(new DeclareWithdrawal($number, 'ada@example.com', 'Ada', 'ada@example.com'));
        $this->shop->jobs->runAll();
        self::assertStringContainsString('Downloads need no sending back', array_last($this->shop->mail->ofKind('withdrawal_received'))->html ?? '');
        $item = $this->shop->returns->forOrder($number)->returns[0]->items[0];
        self::assertInstanceOf(ReturnedItemView::class, $item);

        return [$item->downloads, $item->withdrawalLost];
    }

    private function cart(int $product): CartOwner
    {
        return new CartOwner($this->shop->cartAdding->add(new CartOwner(null), new AddToCart($product))->newToken);
    }

    /** @return list<int> the files checkout's box is about */
    private function asked(CartOwner $cart): array
    {
        return $this->shop->checkoutSummary->summary($cart, new CheckoutDetails())->downloads;
    }

    private function place(CartOwner $cart, bool $ticked): int
    {
        return $this->placeFor($cart, $ticked ? $this->asked($cart) : []);
    }

    /** @param list<int> $downloadsNow */
    private function placeFor(CartOwner $cart, array $downloadsNow, ?string $shipping = null): int
    {
        return $this->shop->placement->placeOrder($cart, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), shippingOption: $shipping, payment: 'bank_transfer', downloadsNow: $downloadsNow))->number;
    }
}
