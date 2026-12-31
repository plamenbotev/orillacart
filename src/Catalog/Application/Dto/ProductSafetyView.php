<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application\Dto;

use OrillaCart\Catalog\Domain\SafetyExemption;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Security\Shows;

/** A product's safety details as staff see them: who made it, who answers for it in the EU, and what is missing. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ProductSafetyView
{
    /**
     * @param string|null                               $from       where its maker comes from: product, brand, category or shop
     * @param list<string>                              $lacks      what the EU asks an offer to show and it does not, a sentence each
     * @param list<array{value: string, label: string}> $exemptions the reasons a product may be left out of the rules for
     */
    public function __construct(
        public ?int $makerId,
        public ?string $maker,
        public ?int $responsibleId,
        public ?string $responsible,
        public ?string $from,
        public ?string $exemption,
        public array $lacks,
        public array $exemptions,
    ) {}

    /** @param \Closure(Text): string $say in the reader's language */
    public static function of(SafetyFacts $facts, \Closure $say): self
    {
        return new self(
            $facts->maker?->id(),
            $facts->maker?->name(),
            $facts->responsible?->id(),
            $facts->responsible?->name(),
            $facts->from,
            $facts->exemption?->value,
            array_map(static fn(SafetyLack $lack): string => $say($lack->label()), $facts->lacks),
            array_map(static fn(SafetyExemption $reason): array => ['value' => $reason->value, 'label' => $say($reason->label())], SafetyExemption::cases()),
        );
    }
}
