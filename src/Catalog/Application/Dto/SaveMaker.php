<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\Maker;
use Symfony\Component\Validator\Constraints as Assert;

/** Command: a maker as the shop describes it, and what it makes. */
final readonly class SaveMaker
{
    /**
     * @param list<int> $brandIds
     * @param list<int> $categoryIds
     */
    public function __construct(
        #[Assert\NotBlank(normalizer: 'trim', message: 'Name the maker.')]
        #[Assert\Length(max: Maker::MAX_NAME_LENGTH)]
        public string $name,
        /** The postal address, its lines as they are to show. */
        #[Assert\NotBlank(normalizer: 'trim', message: 'Give the postal address.')]
        #[Assert\Length(max: Maker::MAX_ADDRESS_LENGTH)]
        public string $address,
        /** Two letters, such as "DE". */
        #[Assert\Regex(pattern: '/^[A-Z]{2}\z/', message: 'Choose the country.')]
        public string $country,
        /** An email address, or a web page with a way to write to them. */
        #[Assert\NotBlank(normalizer: 'trim', message: 'Give an email address or a web page.')]
        #[Assert\Length(max: Maker::MAX_CONTACT_LENGTH)]
        public string $contact,
        /** For a maker outside the EU: which of the shop's makers, one in the EU, is its responsible person there. */
        #[Assert\Positive]
        public ?int $responsibleId = null,
        /** It makes everything of these brands. */
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $brandIds = [],
        /** It makes everything in these categories and those below them. */
        #[Assert\Count(max: 1000)]
        #[Assert\All([new Assert\Type('int'), new Assert\Positive()])]
        public array $categoryIds = [],
        /** It makes every product that no other maker is named for. */
        public bool $makesTheRest = false,
    ) {}
}
