<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Shared\Security\Shows;

/** A maker as the admin lists it, with what it makes. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class MakerView
{
    /**
     * @param list<int> $brandIds
     * @param list<int> $categoryIds
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $address,
        public string $country,
        public string $contact,
        public ?int $responsibleId,
        public array $brandIds,
        public array $categoryIds,
        public bool $makesTheRest,
        /** Its country is in the EU, so it can be a responsible person and needs none. */
        public bool $inEu,
        /** It is outside the EU and names nobody there who answers for its products. */
        public bool $lacksResponsible,
    ) {}

    public static function of(Maker $maker, bool $inEu, bool $lacksResponsible): self
    {
        return new self($maker->id(), $maker->name(), $maker->address(), $maker->country(), $maker->contact(), $maker->responsibleId(), $maker->brandIds(), $maker->categoryIds(), $maker->makesTheRest(), $inEu, $lacksResponsible);
    }
}
