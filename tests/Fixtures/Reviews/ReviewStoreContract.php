<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Reviews;

use OrillaCart\Reviews\Domain\NewReview;
use OrillaCart\Reviews\Domain\Rating;
use OrillaCart\Reviews\Domain\Review;
use OrillaCart\Reviews\Domain\ReviewStatus;
use OrillaCart\Reviews\Domain\ReviewStore;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of product reviews does, the site's comments and the tests' alike (PLAN 1160): which products
 * take reviews and whose may be read, a review published or held as the site says, who reviewed a product already
 * (by account or by email, letter case aside), the published ones newest first by page, and the stars of each
 * product.
 */
abstract class ReviewStoreContract extends TestCase
{
    /** Emails no shopper has. */
    protected const string EMAIL = 'contract-1160-';
    abstract protected function reviews(): ReviewStore;

    /** A product the store sees: published or not, open to reviews or not, with a password the visitor did not give or none. */
    abstract protected function product(bool $published = true, bool $open = true, bool $password = false): int;

    /** The site holds new reviews for approval from now on. */
    abstract protected function holdNewReviews(): void;

    /** The site lets only logged-in users write from now on. */
    abstract protected function requireLogin(): void;

    /** An account on the site with the email: a customer who reviews is one. */
    abstract protected function account(string $email): int;

    public function testWhichProductsTakeReviewsAndWhoseMayBeRead(): void
    {
        $reviews = $this->reviews();
        $open = $this->product();
        $closed = $this->product(open: false);
        $draft = $this->product(published: false);
        $guarded = $this->product(password: true);

        self::assertSame([true, true, true], [$reviews->isOpen($open), $reviews->isReadable($open), $reviews->isReadable($open, true)]);
        self::assertSame([false, true], [$reviews->isOpen($closed), $reviews->isReadable($closed)], 'closed to new ones, the old still read');
        self::assertSame([false, false], [$reviews->isOpen($draft), $reviews->isReadable($draft)]);
        self::assertSame([false, false, false], [$reviews->isOpen($guarded), $reviews->isReadable($guarded), $reviews->isReadable($guarded, true)], 'the visitor did not give its password');
        self::assertFalse($reviews->loginRequired());
        $this->requireLogin();
        self::assertTrue($this->reviews()->loginRequired());
    }

    public function testAReviewIsPublishedOrHeldAsTheSiteSays(): void
    {
        $reviews = $this->reviews();
        $lamp = $this->product();

        $published = $reviews->add(new NewReview($lamp, 4, 'Warm light.', 'Bob', self::EMAIL . 'bob@example.com', null, false));
        self::assertSame([$lamp, 4, 'Warm light.', 'Bob', false, ReviewStatus::Published], [$published->productId, $published->rating, $published->text, $published->authorName, $published->verified, $published->status]);
        $signed = $reviews->add(new NewReview($lamp, 5, 'Bright.', '', self::EMAIL . 'cid@example.com', $this->account(self::EMAIL . 'cid@example.com'), true));
        self::assertSame(['Customer', true], [$signed->authorName, $signed->verified], 'a customer without a name is signed by the store');

        $this->holdNewReviews();
        $held = $this->reviews()->add(new NewReview($lamp, 1, 'Too dim.', 'Eve', self::EMAIL . 'eve@example.com', null, false));
        self::assertSame(ReviewStatus::Held, $held->status);
        [$page, $count] = $this->reviews()->published($lamp, 0, 10);
        self::assertSame([[$signed->id, $published->id], 2], [self::ids($page), $count], 'the held one is not shown');
    }

    public function testWhoReviewedAProductAlready(): void
    {
        $reviews = $this->reviews();
        $lamp = $this->product();
        $vase = $this->product();
        $cid = $this->account(self::EMAIL . 'cid@example.com');
        $dan = $this->account(self::EMAIL . 'dan@example.com');
        $reviews->add(new NewReview($lamp, 4, 'Warm light.', 'Bob', self::EMAIL . 'bob@example.com', null, false));
        $reviews->add(new NewReview($lamp, 5, 'Bright.', 'Cid', self::EMAIL . 'cid@example.com', $cid, false));
        $reviews->add(new NewReview($lamp, 3, 'Fine.', 'Ann', '', null, false, emailWithheld: true));
        $this->holdNewReviews();
        $this->reviews()->add(new NewReview($lamp, 1, 'Too dim.', 'Eve', self::EMAIL . 'eve@example.com', null, false));
        $reviews = $this->reviews();

        self::assertTrue($reviews->hasReviewed($lamp, null, mb_strtoupper(self::EMAIL . 'bob@example.com')), 'by email, letter case aside');
        self::assertTrue($reviews->hasReviewed($lamp, $cid, self::EMAIL . 'other@example.com'), 'by account');
        self::assertTrue($reviews->hasReviewed($lamp, null, self::EMAIL . 'eve@example.com'), 'a held one counts');
        self::assertFalse($reviews->hasReviewed($vase, $cid, self::EMAIL . 'bob@example.com'), 'another product');
        self::assertFalse($reviews->hasReviewed($lamp, $dan, self::EMAIL . 'dan@example.com'));
        self::assertFalse($reviews->hasReviewed($lamp, null, ''), 'no email is no one\'s, though a review was kept without one');
    }

    public function testAnAccountsEmailIsKnownWhateverItsLetterCase(): void
    {
        $this->account(self::EMAIL . 'Owner@Example.com');
        $reviews = $this->reviews();

        self::assertTrue($reviews->isAccountEmail(self::EMAIL . 'owner@example.com'));
        self::assertTrue($reviews->isAccountEmail(mb_strtoupper(self::EMAIL . 'owner@example.com')));
        self::assertFalse($reviews->isAccountEmail(self::EMAIL . 'guest@example.com'));
        self::assertFalse($reviews->isAccountEmail(''));
    }

    public function testThePublishedAreNewestFirstByPageAndEachProductHasItsStars(): void
    {
        $reviews = $this->reviews();
        $lamp = $this->product();
        $vase = $this->product();
        $none = $this->product();
        $ids = [];
        foreach ([[5, 'ann'], [4, 'bob'], [5, 'cid'], [2, 'dan']] as [$stars, $who]) {
            $ids[] = $reviews->add(new NewReview($lamp, $stars, "Review by {$who}.", ucfirst($who), self::EMAIL . $who . '@example.com', null, false))->id;
        }
        $reviews->add(new NewReview($vase, 3, 'Fine vase.', 'Eve', self::EMAIL . 'eve@example.com', null, false));
        $this->holdNewReviews();
        $this->reviews()->add(new NewReview($vase, 1, 'Broke.', 'Fay', self::EMAIL . 'fay@example.com', null, false));
        $reviews = $this->reviews();

        [$page, $count] = $reviews->published($lamp, 1, 2);
        self::assertSame([[$ids[2], $ids[1]], 4], [self::ids($page), $count], 'the second and third newest, and how many there are');
        [$page, $count] = $reviews->published($none, 0, 10);
        self::assertSame([[], 0], [$page, $count]);

        $ratings = $reviews->ratings([$lamp, $vase, $none]);
        ksort($ratings);
        self::assertSame([$lamp, $vase], array_keys($ratings), 'a product without published reviews is left out');
        self::assertSame([[2 => 1, 4 => 1, 5 => 2], 4], [self::stars($ratings[$lamp]), $ratings[$lamp]->count()]);
        self::assertSame([[3 => 1], 1], [self::stars($ratings[$vase]), $ratings[$vase]->count()], 'the held one counts for nothing');
        self::assertSame([], $reviews->ratings([]));
    }

    /**
     * @param list<Review> $reviews
     *
     * @return list<int>
     */
    private static function ids(array $reviews): array
    {
        return array_map(static fn(Review $review): int => $review->id, $reviews);
    }

    /** @return array<int, int> */
    private static function stars(Rating $rating): array
    {
        $stars = $rating->stars;
        ksort($stars);

        return $stars;
    }
}
