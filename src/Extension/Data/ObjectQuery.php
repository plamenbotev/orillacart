<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * Which of an add-on's objects, in what order. Since version 42.
 *
 *     new ObjectQuery(['startsAt >=' => $today, 'state in' => ['new', 'moved'], 'order !=' => null], orderBy: '-startsAt', limit: 20)
 */
final readonly class ObjectQuery
{
    /**
     * @param array<string, mixed> $where   what each must match: an indexed field, or id, created_at or updated_at, and
     *                                      after a space how it compares: = (when none is said), !=, <, <=, >, >=, in
     *                                      or not in, which take a list of up to 100. null is what is empty
     * @param string               $orderBy one of the same, after a "-" for the last first
     * @param int                  $limit   1 to 200
     * @param string|null          $after   the `next` of the page before, of the same query
     */
    public function __construct(
        public array $where = [],
        public string $orderBy = 'id',
        public int $limit = 50,
        public ?string $after = null,
    ) {}
}
