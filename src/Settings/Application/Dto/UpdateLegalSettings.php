<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application\Dto;

use OrillaCart\Settings\Domain\OrderButton;
use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateLegalSettings
{
    public function __construct(
        #[Assert\Positive]
        public ?int $terms = null,
        #[Assert\Positive]
        public ?int $withdrawal = null,
        #[Assert\Positive]
        public ?int $delivery = null,
        #[Assert\Positive]
        public ?int $legalNotice = null,
        public bool $acceptTerms = false,
        #[Assert\Choice(callback: [OrderButton::class, 'values'])]
        public string $orderButton = 'place_order',
        #[Assert\Positive]
        public ?int $withdrawalForm = null,
        /** Checkout asks buyers of downloads to get them at once and accept that they lose the right to withdraw. */
        public bool $askDownloadsNow = false,
    ) {}
}
