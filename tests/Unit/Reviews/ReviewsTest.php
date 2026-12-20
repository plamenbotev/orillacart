<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Reviews;

use OrillaCart\Cart\Application\Dto\AddToCart;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Checkout\Application\Dto\CreateOrder;
use OrillaCart\Checkout\Application\Dto\EditedItem;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\SavePaymentMethod;
use OrillaCart\Reviews\Application\Dto\ReviewInvitationView;
use OrillaCart\Reviews\Application\Dto\UpdateReviewSettings;
use OrillaCart\Reviews\Application\Dto\WriteReview;
use OrillaCart\Reviews\Application\Reviews;
use OrillaCart\Reviews\Application\ReviewTokens;
use OrillaCart\Reviews\Domain\ReviewRuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Reviews\InMemoryReviewSettings;
use OrillaCart\Tests\Fixtures\Reviews\InMemoryReviewStore;
use PHPUnit\Framework\TestCase;

final class ReviewsTest extends TestCase
{
    private TestShop $shop;
    private InMemoryReviewStore $store;
    private Reviews $reviews;
    private ReviewTokens $tokens;

    protected function setUp(): void
    {
        $this->shop = new TestShop();
        $this->shop->content->add(20, 'E-book');
        $this->shop->products->save(20, new SaveProduct('8', 'virtual'));
        $this->shop->content->add(30, 'Album');
        $this->shop->products->save(30, new SaveProduct('12', 'virtual'));
        $this->shop->paymentMethods->update('bank_transfer', new SavePaymentMethod('Bank transfer', true));
        $this->reviews = new Reviews($this->store = new InMemoryReviewStore(), new InMemoryReviewSettings(), $this->shop->orders, $this->shop->accounts, $this->shop->productTranslations, $this->tokens = new ReviewTokens($this->shop->signatures, $this->shop->clock));
    }

    public function testAnyoneReviewsOnceAndABuyersReviewIsMarked(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada', 'Lovelace');
        $this->order(20, 'ada@example.com', $ada, paid: true);

        $invitation = $this->reviews->invitation(20, $ada);
        self::assertTrue($invitation->open);
        self::assertSame('Ada L.', $invitation->author, 'the first name and the first letter of the last');
        self::assertTrue($invitation->verified);

        $written = $this->reviews->write(20, new WriteReview(5, 'Read it twice.'), $ada);
        self::assertSame('published', $written->status);
        self::assertTrue($written->review?->verified);
        self::assertSame(ReviewInvitationView::REVIEWED, $this->reviews->invitation(20, $ada)->reason);

        $guest = $this->reviews->write(20, new WriteReview(2, 'Too short.', 'Bob', 'bob@example.com'), null);
        self::assertSame(['held', null], [$guest->status, $guest->review], 'a guest is told the same whatever became of the review');
        $kept = array_values(array_filter($this->store->reviews, static fn(array $kept): bool => $kept[1]->authorEmail === 'bob@example.com'))[0][1] ?? null;
        self::assertSame(['Bob', false], [$kept?->authorName, $kept?->verified], 'a guest\'s email is not proof of buying');

        $again = $this->reviews->write(20, new WriteReview(1, 'Again.', 'Bobby', 'BOB@example.com'), null);
        self::assertSame(['held', null], [$again->status, $again->review], 'answered as waiting, and not kept');
        self::assertCount(1, array_filter($this->store->reviews, static fn(array $kept): bool => strcasecmp($kept[1]->authorEmail, 'bob@example.com') === 0));
    }

    public function testAGuestDoesNotReviewUnderACustomersEmailNorLearnsThatItHasAnAccount(): void
    {
        $this->store->accountEmails = ['ada@example.com'];
        $answer = $this->reviews->write(20, new WriteReview(1, 'Awful.', 'Ada', 'ada@example.com'), null);
        $stranger = $this->reviews->write(20, new WriteReview(1, 'Awful.', 'Eve', 'eve@example.com'), null);

        self::assertSame('held', $answer->status, 'as any guest whose review waits');
        self::assertNull($answer->review);
        // Taken as any guest's, so that nothing tells the two apart afterwards; without the email, which is the customer's.
        self::assertSame([['Ada', ''], ['Eve', 'eve@example.com']], array_map(static fn(array $kept): array => [$kept[1]->authorName, $kept[1]->authorEmail], array_values($this->store->reviews)));
        self::assertSame([$answer->status, $answer->review], [$stranger->status, $stranger->review], 'the two answers are the same');
        self::assertTrue($this->store->hasReviewed(20, null, 'eve@example.com'), 'a guest\'s own email is taken');
        self::assertFalse($this->store->hasReviewed(20, null, 'ada@example.com'));
    }

    public function testAnUnpaidOrderMakesNoBuyer(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com');
        $this->order(20, 'ada@example.com', $ada, paid: false);

        self::assertFalse($this->reviews->invitation(20, $ada)->verified);
        self::assertFalse($this->reviews->invitation(30, $ada)->verified);
    }

    /** PLAN 1135: a test order is no purchase (design 62), by account or by its review link; nor one called off. */
    public function testATestOrderMakesNoBuyer(): void
    {
        $ada = $this->shop->accounts->add('ada@example.com', 'Ada', 'Lovelace');
        $test = $this->shop->manualOrders->create(new CreateOrder('ada@example.com', new AddressData('Ada', 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), [new EditedItem(20, 1)], customerId: $ada, paid: true, test: true), 7);

        self::assertFalse($this->reviews->invitation(20, $ada)->verified, 'by the account');
        self::assertFalse($this->reviews->invitation(20, null, $this->tokens->issue($test->number, 20))->verified, 'by the order\'s review link');
        self::assertSame([], $this->shop->orders->boughtProducts($ada, 'ada@example.com', [20]));
        self::assertFalse($test->purchase);

        $sale = $this->order(30, 'ada@example.com', $ada, paid: true);
        $this->shop->refunds->refund($sale, new MakeRefund('12'), 7);
        self::assertSame('refunded', $this->shop->orders->order($sale)->status);
        self::assertTrue($this->reviews->invitation(30, $ada)->verified, 'refunded in full, it was still bought: the buyer may say why it went back');
    }

    public function testTheReviewLinkOfAnOrderMakesAGuestABuyerOfWhatTheyPaidFor(): void
    {
        $number = $this->order(20, 'grace@example.com', null, paid: true);
        $token = $this->tokens->issue($number, 20);

        $invitation = $this->reviews->invitation(20, null, $token);
        self::assertSame(['Grace H.', true], [$invitation->author, $invitation->verified]);
        self::assertNull($this->reviews->invitation(30, null, $token)->author, 'the link is for its own product alone');
        self::assertNull($this->reviews->invitation(20, null, $this->shop->receipts->issue($number))->author, 'a receipt\'s token is no review link');

        $written = $this->reviews->write(20, new WriteReview(4, 'Good.', 'Someone else', 'other@example.com', $token), null);
        self::assertSame(['Grace H.', true], [$written->review?->author, $written->review?->verified], 'the order says who wrote it');
        self::assertSame('grace@example.com', $this->store->reviews[0][1]->authorEmail);

        try {
            $this->reviews->write(30, new WriteReview(4, 'Good.', token: $token), null);
            self::fail('a link for another product was taken');
        } catch (ReviewRuleViolation $e) {
            self::assertSame('orillacart_review_receipt', $e->errorCode);
        }
        $this->expectException(ReviewRuleViolation::class);
        $this->reviews->write(30, new WriteReview(4, 'Good.', token: '1-30-1-' . str_repeat('0', 32)), null);
    }

    public function testAReviewLinkExpires(): void
    {
        $number = $this->order(20, 'grace@example.com', null, paid: true);
        $token = $this->tokens->issue($number, 20);

        $this->shop->clock->modify('+' . (ReviewTokens::VALID_DAYS - 1) . ' days');
        self::assertSame('Grace H.', $this->reviews->invitation(20, null, $token)->author);
        $this->shop->clock->modify('+1 day');
        self::assertNull($this->reviews->invitation(20, null, $token)->author, 'too old: a visitor like any other');
    }

    public function testAPageNumberPastAnyShopsReviewsIsTheLastOneTaken(): void
    {
        self::assertSame(Reviews::MAX_PAGE, $this->reviews->page(20, \PHP_INT_MAX)->page);
        self::assertSame([], $this->reviews->page(20, \PHP_INT_MAX)->reviews);
    }

    public function testOnlyBuyersWhenTheShopSaysSo(): void
    {
        $this->reviews->updateSettings(new UpdateReviewSettings('buyers'));
        $ada = $this->shop->accounts->add('ada@example.com');

        self::assertSame(ReviewInvitationView::LOG_IN, $this->reviews->invitation(20, null)->reason, 'a guest logs in, or comes from their receipt');
        self::assertSame(ReviewInvitationView::BUYERS_ONLY, $this->reviews->invitation(20, $ada)->reason);
        try {
            $this->reviews->write(20, new WriteReview(5, 'Great.'), $ada);
            self::fail('a customer who did not buy it reviewed it');
        } catch (ReviewRuleViolation $e) {
            self::assertSame('orillacart_reviews_buyers_only', $e->errorCode);
        }

        $this->order(20, 'ada@example.com', $ada, paid: true);
        self::assertTrue($this->reviews->invitation(20, $ada)->open);
    }

    public function testNoReviewsWhenOffOrClosedAndTheSiteMayAskGuestsToLogIn(): void
    {
        $this->store->closed = [30];
        self::assertSame(ReviewInvitationView::CLOSED, $this->reviews->invitation(30, null)->reason);

        $this->store->loginRequired = true;
        self::assertSame(ReviewInvitationView::LOG_IN, $this->reviews->invitation(20, null)->reason, 'Settings → Discussion asks commenters to log in');

        $this->reviews->updateSettings(new UpdateReviewSettings('off'));
        self::assertFalse($this->reviews->shown());
        self::assertSame(ReviewInvitationView::OFF, $this->reviews->invitation(20, null)->reason);
        $this->expectException(ReviewRuleViolation::class);
        $this->reviews->write(20, new WriteReview(5, 'Great.', 'Bob', 'bob@example.com'), null);
    }

    public function testThePageAndTheStarsCountOnlyPublishedReviews(): void
    {
        foreach ([5, 4, 4] as $i => $stars) {
            $this->reviews->write(20, new WriteReview($stars, 'Fine.', "Reader {$i}", "reader{$i}@example.com"), null);
        }
        $this->store->hold = true;
        $held = $this->reviews->write(20, new WriteReview(1, 'Bad.', 'Troll', 'troll@example.com'), null);
        self::assertSame('held', $held->status);

        $page = $this->reviews->page(20);
        self::assertNotNull($page->rating);
        self::assertSame(['4.3', 3, [5 => 1, 4 => 2, 3 => 0, 2 => 0, 1 => 0]], [$page->rating->average, $page->rating->count, $page->rating->stars]);
        self::assertSame(['Reader 2', 'Reader 1', 'Reader 0'], array_map(static fn($review): string => $review->author, $page->reviews), 'newest first');
        self::assertSame([20], array_keys($this->reviews->ratings([20, 30])), 'products without reviews are left out');
    }

    public function testAProductThatIsNotPublishedShowsNoReviewsAndTakesNone(): void
    {
        $this->reviews->write(20, new WriteReview(5, 'Fine.', 'Bob', 'bob@example.com'), null);
        $this->store->unpublished = [20];

        $page = $this->reviews->page(20, 1, forAnyone: true);
        self::assertSame([null, [], 1, 1], [$page->rating, $page->reviews, $page->page, $page->pages], 'as for a product that does not exist');
        self::assertSame([], $this->reviews->page(20)->reviews);
        self::assertSame(ReviewInvitationView::CLOSED, $this->reviews->invitation(20, null)->reason);
        $this->expectExceptionMessage('This product takes no reviews.');
        $this->reviews->write(20, new WriteReview(1, 'Awful.', 'Eve', 'eve@example.com'), null);
    }

    public function testAProductWithAPasswordShowsItsReviewsOnlyToWhoGaveItAndNeverToAnyone(): void
    {
        $this->reviews->write(20, new WriteReview(5, 'Fine.', 'Bob', 'bob@example.com'), null);

        $this->store->passwords = [20 => false];
        self::assertNull($this->reviews->page(20)->rating);
        self::assertSame([], $this->reviews->page(20)->reviews);
        self::assertSame(ReviewInvitationView::CLOSED, $this->reviews->invitation(20, null)->reason);
        try {
            $this->reviews->write(20, new WriteReview(1, 'Awful.', 'Eve', 'eve@example.com'), null);
            self::fail('a visitor without the password reviewed the product');
        } catch (ReviewRuleViolation $e) {
            self::assertSame('orillacart_reviews_closed', $e->errorCode);
        }

        $this->store->passwords = [20 => true];
        self::assertCount(1, $this->reviews->page(20)->reviews, 'on the page the password opened');
        self::assertTrue($this->reviews->invitation(20, null)->open);
        self::assertSame([], $this->reviews->page(20, 1, forAnyone: true)->reviews, 'the answer anyone gets is the same for all');
        self::assertNull($this->reviews->page(20, 1, forAnyone: true)->rating);
    }

    private function order(int $productId, string $email, ?int $customerId, bool $paid): int
    {
        $owner = new CartOwner($this->shop->cartAdding->add(new CartOwner(null, $customerId), new AddToCart($productId))->newToken, $customerId);
        $placed = $this->shop->placement->placeOrder($owner, new PlaceOrder($email, new AddressData($email === 'grace@example.com' ? 'Grace' : 'Ada', $email === 'grace@example.com' ? 'Hopper' : 'Lovelace', '1 Vitosha Blvd', 'Sofia', '1000', 'BG', '+359 2 000 0000'), payment: 'bank_transfer'));
        if ($paid) {
            $this->shop->orderPayments->markPaid($placed->number, 'T-1');
        }

        return $placed->number;
    }
}
