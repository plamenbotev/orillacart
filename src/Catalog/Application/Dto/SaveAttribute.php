<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\AttributeDraft;
use OrillaCart\Shared\Validation\StaysWhenLeftOut;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An attribute being saved, with all its options in display order; an existing attribute keeps its id.
 */
final readonly class SaveAttribute
{
    /**
     * @param list<SaveOption>           $options
     * @param array<string, string>|null $translations
     */
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: AttributeDraft::MAX_NAME_LENGTH)]
        public string $name,
        #[Assert\Count(min: 1, minMessage: 'Give the attribute at least one option.')]
        #[Assert\Valid]
        public array $options,
        public bool $required = false,
        public bool $priceHidden = false,
        #[Assert\Positive]
        public ?int $id = null,
        /** The name in the site's other languages, by locale ({"de_DE": "Farbe"}); null leaves them as they are. */
        #[Assert\All([new Assert\Type('string')])]
        #[StaysWhenLeftOut]
        public ?array $translations = null,
        /** The product page's specifications list it with its options. */
        public bool $inSpecifications = true,
    ) {}

    /**
     * An attribute as it stands, to save again.
     *
     * @param bool $asNew for another product: it and its options are made anew there, not moved
     */
    public static function of(AttributeView $attribute, bool $asNew = false): self
    {
        return new self(
            $attribute->name,
            array_map(static fn(OptionView $option): SaveOption => new SaveOption($option->name, $option->adjustment, $asNew ? null : $option->id, $option->adjustmentKind), $attribute->options),
            $attribute->required,
            $attribute->priceHidden,
            $asNew ? null : $attribute->id,
            inSpecifications: $attribute->inSpecifications,
        );
    }
}
