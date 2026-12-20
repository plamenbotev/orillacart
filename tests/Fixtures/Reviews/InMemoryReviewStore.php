<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Reviews;

use OrillaCart\Reviews\Domain\NewReview;
use OrillaCart\Reviews\Domain\Rating;
use OrillaCart\Reviews\Domain\Review;
use OrillaCart\Reviews\Domain\ReviewStatus;
use OrillaCart\Reviews\Domain\ReviewStore;

/**
 * Reviews as the comments would keep them: new ones published unless $hold, products open unless closed,
 * published unless listed as not, and without a password unless given one.
 *
 * It takes no transactions, unlike the shop's own tables' fakes (PLAN 1190): the real store writes a review as a
 * WordPress comment, through WordPress on its own connection, which the shop's transactions do not hold, and
 * WordPress mails the moderators as it saves one, which must not happen inside a transaction.
 */
final class InMemoryReviewStore implements ReviewStore
{
    /** @var list<array{Review, NewReview}> */
    public array $reviews = [];
    /** @var list<int> */
    public array $closed = [];
    /** @var list<int> drafts, private products and those in the trash */
    public array $unpublished = [];
    /** @var array<int, bool> the products with a password, and whether the visitor gave it */
    public array $passwords = [];
    public bool $hold = false;
    public bool $loginRequired = false;

    public function isOpen(int $productId): bool
    {
        return $this->isReadable($productId) && !\in_array($productId, $this->closed, true);
    }

    public function isReadable(int $productId, bool $byAnyone = false): bool
    {
        return !\in_array($productId, $this->unpublished, true) && (!isset($this->passwords[$productId]) || (!$byAnyone && $this->passwords[$productId]));
    }

    public function loginRequired(): bool
    {
        return $this->loginRequired;
    }

    public function add(NewReview $review): Review
    {
        // A customer whose account has no name is signed "Customer", as the comments sign them (PLAN 1160).
        $saved = new Review(\count($this->reviews) + 1, $review->productId, $review->rating, $review->text, $review->authorName !== '' ? $review->authorName : 'Customer', $review->verified, $this->hold ? ReviewStatus::Held : ReviewStatus::Published, new \DateTimeImmutable('2026-10-17 12:00:00 UTC'));
        $this->reviews[] = [$saved, $review];

        return $saved;
    }

    /** @var list<string> */
    public array $accountEmails = [];

    public function isAccountEmail(string $email): bool
    {
        // Letter case aside, as the site's users table compares emails (PLAN 1160).
        return $email !== '' && \in_array(mb_strtolower($email), array_map(mb_strtolower(...), $this->accountEmails), true);
    }

    /** By account, or by email letter case aside; no email is no one's, as the comments ask for none then (PLAN 1160). */
    public function hasReviewed(int $productId, ?int $customerId, string $email): bool
    {
        foreach ($this->reviews as [$saved, $review]) {
            if ($review->productId === $productId && (($customerId !== null && $review->customerId === $customerId) || ($email !== '' && strcasecmp($review->authorEmail, $email) === 0))) {
                return true;
            }
        }

        return false;
    }

    public function published(int $productId, int $offset, int $limit): array
    {
        $published = array_values(array_filter(array_reverse(array_column($this->reviews, 0)), static fn(Review $review): bool => $review->productId === $productId && $review->status === ReviewStatus::Published));

        return [\array_slice($published, $offset, $limit), \count($published)];
    }

    public function ratings(array $productIds): array
    {
        $stars = [];
        foreach (array_column($this->reviews, 0) as $review) {
            \assert($review instanceof Review);
            if ($review->status === ReviewStatus::Published && \in_array($review->productId, $productIds, true)) {
                $stars[$review->productId][$review->rating] = ($stars[$review->productId][$review->rating] ?? 0) + 1;
            }
        }

        return array_map(static fn(array $counts): Rating => new Rating($counts), $stars);
    }
}
