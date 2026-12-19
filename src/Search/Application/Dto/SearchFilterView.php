<?php

declare(strict_types=1);

namespace OrillaCart\Search\Application\Dto;

use OrillaCart\Search\Domain\SearchFilter;
use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class SearchFilterView
{
    /**
     * @param list<string> $attributes
     */
    public function __construct(
        public int $id,
        public string $label,
        public string $key,
        public array $attributes,
        public int $position,
        /** @var array<string, string> the label in the site's other languages, by locale */
        public array $translations = [],
    ) {}

    /**
     * @param array<string, string> $translations
     */
    public static function fromFilter(SearchFilter $filter, array $translations = []): self
    {
        return new self($filter->id(), $filter->label(), $filter->key(), $filter->attributes(), $filter->position(), $translations);
    }
}
