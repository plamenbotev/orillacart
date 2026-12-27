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
        self::assertTrue($this->shop->checkoutSummary->summary($cart, new CheckoutDetails())->hasDownloads);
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

    public function testNothingIsAskedOfAnOrderWithoutDownloadsOrWhereTheShopDoesNotAsk(): void
    {
        self::assertFalse($this->shop->checkoutSummary->summary($this->cart(self::COURSE), new CheckoutDetails())->hasDownloads);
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

    /** @return array{int|null, bool} how often it was downloaded, and whether the right is lost, as the shop sees it */
    private function withdrawn(int $number, bool $download): array
    {
        $this->shop->orderPayments->markPaidByShop($number, '', 1);
        if ($download) {
            $this->shop->downloads->open(substr($this->shop->orders->order($number)->downloads[0]->url, -64));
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

    private function place(CartOwner $cart, bool $downloadsNow): int
    {
        return $this->shop->placement->placeOrder($cart, new PlaceOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer', downloadsNow: $downloadsNow))->number;
    }
}
