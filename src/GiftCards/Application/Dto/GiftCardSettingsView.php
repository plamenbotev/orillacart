<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Application\Dto;

use OrillaCart\GiftCards\Domain\GiftCardSettings;
use OrillaCart\Shared\Security\Shows;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * How the shop sells gift cards; also the command that changes it.
 */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class GiftCardSettingsView
{
    /**
     * @param list<int> $productIds products sold as gift cards
     */
    public function __construct(
        #[Assert\Count(max: 100)]
        #[Assert\All([new Assert\Positive()])]
        public array $productIds = [],
        #[Assert\Range(min: 1, max: GiftCardSettings::MAX_MONTHS)]
        public ?int $validMonths = null,
        /** Orders holding gift cards are paid with money only: not with gift cards or store credit. */
        public bool $paidWithMoneyOnly = true,
    ) {}

    public static function of(GiftCardSettings $settings): self
    {
        return new self($settings->productIds, $settings->validMonths, $settings->paidWithMoneyOnly);
    }
}
