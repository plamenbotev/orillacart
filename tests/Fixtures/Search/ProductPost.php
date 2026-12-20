<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

/**
 * A product's post as the site keeps it, for the tests' product texts to give as the site's would
 * (ProductTextsContract): its words, its status and where it is filed.
 */
final readonly class ProductPost
{
    /**
     * @param list<list<string>> $categories each category the product is in, by the names from the top down
     * @param list<string>       $brands
     * @param list<string>       $tags
     * @param string             $publishedAt in UTC
     * @param bool               $product     false for another kind of post, such as a page
     */
    public function __construct(
        public string $title,
        public string $status = 'publish',
        public string $password = '',
        public string $excerpt = '',
        public string $content = '',
        public array $categories = [],
        public array $brands = [],
        public array $tags = [],
        public int $menuOrder = 0,
        public string $publishedAt = '2026-10-01 09:30:00',
        public bool $product = true,
    ) {}
}
