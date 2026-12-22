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
     * A query as an add-on writes it: fields and how they compare ("priority >"), over what the store can filter and
     * sort by.
     *
     * @param array<string, string>                         $indexed the kinds of the object's indexed fields, by field
     * @param array<mixed>                                  $where
     * @param string                                        $orderBy a field, after a "-" for the other way
     * @param list<mixed>|null                              $cursor  where the page starts (cursorOf())
     * @param \Closure(string, string, mixed): mixed        $value   a value to compare the field with, as the store
     *                                                               keeps them: given the field, its kind and the value
     *
     * @throws RecordRefused
     */
    public static function of(array $indexed, array $where, string $orderBy, int $limit, ?array $cursor, \Closure $value): self
    {
        $filters = [];
        foreach ($where as $key => $compared) {
            $parts = explode(' ', trim((string) $key), 2);
            $field = $parts[0];
            $operator = trim($parts[1] ?? '=');
            if (!\in_array($operator, ['=', '!=', '<', '<=', '>', '>=', 'in', 'not in'], true)) {
                throw new RecordRefused('"%s" is not a comparison; use =, !=, <, <=, >, >=, in or not in.', values: [$operator]);
            }
            $kind = match ($field) {
                'id' => 'id',
                'created_at', 'updated_at' => 'moment',
                default => $indexed[$field] ?? throw new RecordRefused('"%s" is not indexed: a query filters on the fields the declaration indexes (%s), the references, id, created_at or updated_at.', values: [$field, $indexed === [] ? 'none' : implode(', ', array_keys($indexed))]),
            };
            if ($operator === 'in' || $operator === 'not in') {
                if (!\is_array($compared) || !array_is_list($compared) || \count($compared) > self::MOST_IN) {
                    throw new RecordRefused('"%s %s" takes a list of at most %d values.', values: [$field, $operator, self::MOST_IN]);
                }
                $compared = array_map(static fn(mixed $one): mixed => $one === null ? null : $value($field, $kind, $one), $compared);
            } elseif ($compared !== null) {
                $compared = $value($field, $kind, $compared);
            } elseif ($operator !== '=' && $operator !== '!=') {
                throw new RecordRefused('"%s %s" cannot compare with null: = null and != null find what is empty and what is not.', values: [$field, $operator]);
            }
            $filters[] = [$field, $operator, $compared, $kind];
        }
        $descending = str_starts_with($orderBy, '-');
        $orderBy = ltrim($orderBy, '-');
        if (!\in_array($orderBy, ['id', 'created_at', 'updated_at'], true) && !isset($indexed[$orderBy])) {
            throw new RecordRefused('"%s" is not indexed: a query orders by an indexed field, id, created_at or updated_at.', values: [$orderBy]);
        }
        if ($limit < 1 || $limit > self::MOST) {
            throw new RecordRefused('A query takes 1 to %d records.', values: [self::MOST]);
        }

        return new self($filters, $orderBy, $descending, $limit, $cursor);
    }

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
