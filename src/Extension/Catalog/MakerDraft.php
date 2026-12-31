<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** A maker an add-on adds or changes: what it leaves null stays as it is, or empty for a new one. Since version 73. */
final readonly class MakerDraft
{
    /**
     * @param string|null    $address       the postal address without the country
     * @param string|null    $country       two letters, such as "DE"
     * @param string|null    $contact       an email address, or a web page (https) with a way to write to them
     * @param int|null       $responsibleId a maker in the EU who answers for this one's products there; 0 for nobody
     * @param list<int>|null $brandIds      it makes everything of these brands
     * @param list<int>|null $categoryIds   it makes everything in these categories and those below them
     * @param bool|null      $makesTheRest  it makes every product no other maker is named for
     */
    public function __construct(
        public ?string $name = null,
        public ?string $address = null,
        public ?string $country = null,
        public ?string $contact = null,
        public ?int $responsibleId = null,
        public ?array $brandIds = null,
        public ?array $categoryIds = null,
        public ?bool $makesTheRest = null,
    ) {}
}
