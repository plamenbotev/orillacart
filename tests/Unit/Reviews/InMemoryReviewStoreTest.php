<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Reviews;

use OrillaCart\Reviews\Domain\ReviewStore;
use OrillaCart\Tests\Fixtures\Reviews\InMemoryReviewStore;
use OrillaCart\Tests\Fixtures\Reviews\ReviewStoreContract;

/** The tests' reviews, to the same contract as the site's comments (CommentReviewStoreTest). */
final class InMemoryReviewStoreTest extends ReviewStoreContract
{
    private InMemoryReviewStore $store;
    private int $products = 0;

    protected function setUp(): void
    {
        $this->store = new InMemoryReviewStore();
    }

    protected function reviews(): ReviewStore
    {
        return $this->store;
    }

    protected function product(bool $published = true, bool $open = true, bool $password = false): int
    {
        $id = ++$this->products;
        if (!$published) {
            $this->store->unpublished[] = $id;
        }
        if (!$open) {
            $this->store->closed[] = $id;
        }
        if ($password) {
            $this->store->passwords[$id] = false;
        }

        return $id;
    }

    protected function holdNewReviews(): void
    {
        $this->store->hold = true;
    }

    protected function requireLogin(): void
    {
        $this->store->loginRequired = true;
    }

    protected function account(string $email): int
    {
        $this->store->accountEmails[] = $email;

        return 500 + \count($this->store->accountEmails);
    }
}
