<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Domain;

/** What the shop says of a maker, before it is checked (Maker). */
final readonly class MakerDraft
{
    /**
     * @param string    $contact       an email address or a web page
     * @param int|null  $responsibleId the maker's responsible person in the EU, a record of the same kind
     * @param list<int> $brandIds      it makes everything of these brands
     * @param list<int> $categoryIds   and in these categories, and those below them
     * @param bool      $makesTheRest  and what no other maker is named for
     */
    public function __construct(
        public string $name,
        public string $address,
        public string $country,
        public string $contact,
        public ?int $responsibleId = null,
        public array $brandIds = [],
        public array $categoryIds = [],
        public bool $makesTheRest = false,
    ) {}
}
