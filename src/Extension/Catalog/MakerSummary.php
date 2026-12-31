<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** A company the product pages name as a product's maker, or as its responsible person in the EU. Since version 73. */
final readonly class MakerSummary
{
    /**
     * @param string    $address       the postal address without the country, line by line
     * @param string    $country       two letters, such as "DE"
     * @param string    $contact       an email address or a web page
     * @param int|null  $responsibleId for one outside the EU: the maker who answers for its products there
     * @param bool      $inEu          whether it can be a responsible person
     * @param list<int> $brandIds      it makes everything of these brands
     * @param list<int> $categoryIds   it makes everything in these categories and those below them
     * @param bool      $makesTheRest  it makes every product no other maker is named for
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $address,
        public string $country,
        public string $contact,
        public ?int $responsibleId,
        public bool $inEu,
        public array $brandIds,
        public array $categoryIds,
        public bool $makesTheRest,
    ) {}
}
