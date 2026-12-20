<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

use OrillaCart\Shared\Domain\Contract;

/**
 * Where a page of the orders list starts (PLAN 1179). The list goes on from a row it showed: the orders after the
 * last of the page before, or before the first of the page after, found by their place in the list's order, so the
 * database reads only the page however deep it is. A page asked for by its number, as a link or the page picker
 * asks, is counted from the nearer end of the list: the last page reads as little as the first, and only a page
 * in the middle of a long list counts past the orders before it.
 */
final readonly class OrderSeek
{
    /**
     * @param int|null   $page   the page's number, counted from 1; null when it goes on from an order
     * @param Order|null $anchor the order the page goes on from
     */
    private function __construct(
        private ?int $page,
        private ?Order $anchor,
        private bool $backwards,
    ) {}

    /** The page of that number, as the list counts them from its start. */
    public static function page(int $page): self
    {
        Contract::holds($page >= 1, 'A page of the orders is counted from 1.');

        return new self(max(1, $page), null, false);
    }

    /** The orders the list shows after this one: the next page. */
    public static function after(Order $order): self
    {
        return new self(null, $order, false);
    }

    /** The orders the list shows before this one: the page before. */
    public static function before(Order $order): self
    {
        return new self(null, $order, true);
    }

    /**
     * How to read the page out of $total orders, $limit to a page: from which end of the list, past how many of
     * them, how many, and after which order in that direction.
     *
     * @return array{backwards: bool, skip: int, limit: int, anchor: ?Order} backwards: in the list's order turned
     *                                                                      round, the rows read to be turned back
     */
    public function plan(int $total, int $limit): array
    {
        if ($this->page === null) {
            return ['backwards' => $this->backwards, 'skip' => 0, 'limit' => $limit, 'anchor' => $this->anchor];
        }
        $offset = ($this->page - 1) * $limit;
        if ($offset >= $total) {
            return ['backwards' => false, 'skip' => 0, 'limit' => 0, 'anchor' => null];
        }
        $count = min($limit, $total - $offset);
        $fromEnd = $total - $offset - $count;

        return $fromEnd < $offset
            ? ['backwards' => true, 'skip' => $fromEnd, 'limit' => $count, 'anchor' => null]
            : ['backwards' => false, 'skip' => $offset, 'limit' => $count, 'anchor' => null];
    }
}
