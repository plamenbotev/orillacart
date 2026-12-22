<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Dto;

use OrillaCart\Records\Domain\RecordRefused;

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
    /** What is said of an `after` that no page gave. */
    public const string NO_CURSOR = '"after" is the `next` of a page of the same query, or an id.';
    /** The kinds of field that refer to a record: the shop's, or another of the owner's objects. */
    public const array REFERENCES = ['product', 'order', 'customer', 'object'];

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

    /**
     * A cursor for the page after a record: what it is sorted by, then its id.
     *
     * @param list<mixed> $key
     */
    public static function cursorAfter(string $orderBy, array $key): string
    {
        return rtrim(strtr(base64_encode((string) json_encode([$orderBy, ...$key])), '+/', '-_'), '=');
    }

    /**
     * Where a page starts, of the text cursorAfter() made for a query in the same order.
     *
     * @return list<mixed>
     *
     * @throws RecordRefused for any other text
     */
    public static function cursorOf(string $after, string $orderBy): array
    {
        $decoded = json_decode((string) base64_decode(strtr($after, '-_', '+/'), true), true);
        if (!\is_array($decoded) || !array_is_list($decoded) || ($decoded[0] ?? null) !== $orderBy || !\is_int(end($decoded))) {
            throw new RecordRefused(self::NO_CURSOR);
        }

        return \array_slice($decoded, 1);
    }
}
