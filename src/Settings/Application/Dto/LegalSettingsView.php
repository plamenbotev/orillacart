<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application\Dto;

use OrillaCart\Settings\Domain\LegalSettings;
use OrillaCart\Settings\Domain\OrderButton;
use OrillaCart\Shared\Security\Shows;

#[Shows(Shows::ROUTES_RIGHT)]
final readonly class LegalSettingsView
{
    /** @param list<string> $orderButtons */
    public function __construct(
        public ?int $terms,
        public ?int $withdrawal,
        public ?int $delivery,
        public ?int $legalNotice,
        public bool $acceptTerms,
        public string $orderButton,
        public array $orderButtons,
        public ?int $withdrawalForm = null,
        /** Checkout asks buyers of downloads to get them at once and accept that they lose the right to withdraw. */
        public bool $askDownloadsNow = false,
    ) {}

    public static function fromSettings(LegalSettings $settings): self
    {
        return new self($settings->terms, $settings->withdrawal, $settings->delivery, $settings->legalNotice, $settings->acceptTerms, $settings->orderButton->value, OrderButton::values(), $settings->withdrawalForm, $settings->askDownloadsNow);
    }
}
