<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application\Dto;

/**
 * `objects.ticket.query({ where: { state: "open", "priority >": 2, "state in": ["open", "new"] }, order_by: "-created_at", limit: 50, after: page.next })`:
 * filters on indexed fields (references are indexed whatever the declaration says), id and the moments, an order
 * by one indexed field, id, created_at or updated_at, a page, and where the page starts.
 */
final readonly class ObjectQuery
{
    public const int MOST = 200;
    /** The most values `in` and `not in` take. */
    public const int MOST_IN = 100;

    /**
     * @param list<array{string, string, mixed, string}> $where  field, operator (=, !=, <, <=, >, >=, in, not in),
     *                                                           value (a list for in), and the field's declared kind
     *                                                           ("id" for the id, "moment" for created_at and
     *                                                           updated_at; "product", "order", "customer", "object"
     *                                                           for a reference), which decides the column compared
     * @param list<mixed>|null                           $cursor what the last record of the page before was sorted
     *                                                           by, then its id: the page starts after it
     */
    public function __construct(
        public array $where = [],
        public string $orderBy = 'id',
        public bool $descending = false,
        public int $limit = 50,
        public ?array $cursor = null,
    ) {}
}
