<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\Doctrine;

use OrillaCart\Shared\Persistence\FullTextQuery;

/**
 * The words of one search, as its queries all ask for them.
 */
final readonly class SearchedWords
{
    /**
     * @param list<int>|null $ofSku the products with a SKU that starts with the words; null where they are too many to name
     */
    public function __construct(
        public string $text,
        public FullTextQuery $words,
        public ?array $ofSku,
    ) {}
}
