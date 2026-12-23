<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

/**
 * The page of products a Products block shows while it draws the blocks inside it: found once, for all of them.
 *
 * @phpstan-import-type Choices from ShopListing
 */
final readonly class ShownListing
{
    /**
     * @param Choices   $choices
     * @param list<int> $products those of this page that are for show
     */
    public function __construct(
        public ListingScope $scope,
        public array $choices,
        public array $products,
    ) {}
}
