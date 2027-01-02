<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\ProductPost;
use OrillaCart\Catalog\Application\Dto\ProductPostChange;

/**
 * Products as WordPress keeps them: the post, its texts and its terms.
 */
interface ProductPosts
{
    /**
     * @param list<int> $ids
     *
     * @return array<int, ProductPost> by id; a product without its post is left out
     */
    public function of(array $ids): array;

    /**
     * A new product's post, for a row the import adds.
     *
     * @return int the product's id
     */
    public function create(string $name, string $status): int;

    /** Changes what the change names; the rest stays. Categories missing are made, with their parents. */
    public function change(int $id, ProductPostChange $change): void;

    /** Deletes a post the import made for a row it then refused. */
    public function delete(int $id): void;

    /**
     * Moves the product to the trash, where the shop can restore it (design 69).
     *
     * @throws \InvalidArgumentException for no such product
     */
    public function trash(int $id): void;

    /**
     * Runs the work as the user, and as who ran before after it: WordPress writes posts as theirs (their name as
     * the author). Nobody (null) runs it as no user.
     *
     * The texts written are cleaned of scripts whoever the user is, unless the caller says they hold what the user
     * may write as it is: work that runs later than the request that asked for it (a job) knows the user but not the
     * key they came with, nor its role, so the right to HTML as it is was decided by whoever took the request.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param bool          $cleaned false only where the request that brought the texts might write HTML as it is
     *
     * @return T
     */
    public function asUser(?int $userId, \Closure $work, bool $cleaned = true): mixed;
}
