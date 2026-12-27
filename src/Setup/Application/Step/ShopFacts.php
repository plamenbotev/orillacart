<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Application\Step;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Invoicing\Application\Invoices;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Setup\Application\Dto\BusinessAnswers;
use OrillaCart\Setup\Application\Dto\SellingAnswers;
use OrillaCart\Setup\Application\SetupAnswers;
use OrillaCart\Setup\Domain\Regions;

/**
 * What the later steps go by: the answers given so far, or the shop as it is where they were not given.
 */
final readonly class ShopFacts
{
    public function __construct(
        private SettingsService $settings,
        private Invoices $invoices,
        private GeographyService $geography,
    ) {}

    public function country(SetupAnswers $answers): ?string
    {
        return $answers->of(BusinessStep::KEY, BusinessAnswers::class)->country ?? $this->settings->current()->shopCountry;
    }

    /** @return array{string, string} the seller's name and address, on one line */
    public function seller(SetupAnswers $answers): array
    {
        $business = $answers->of(BusinessStep::KEY, BusinessAnswers::class);
        if ($business !== null) {
            return [trim($business->legalName), implode(', ', array_filter([trim($business->street), trim(trim($business->postcode) . ' ' . trim($business->city))], static fn(string $part): bool => $part !== ''))];
        }
        $invoices = $this->invoices->settings();

        return [$invoices->legalName, str_replace("\n", ', ', $invoices->address)];
    }

    public function email(SetupAnswers $answers): string
    {
        return $answers->of(BusinessStep::KEY, BusinessAnswers::class)->email ?? $this->invoices->settings()->email;
    }

    public function phone(SetupAnswers $answers): string
    {
        return $answers->of(BusinessStep::KEY, BusinessAnswers::class)->phone ?? $this->invoices->settings()->phone;
    }

    /**
     * The countries the shop says it sells to consumers in: none where it sells everywhere, which says nothing of any
     * one country, or only to businesses.
     *
     * @return list<string>
     */
    public function consumersIn(SetupAnswers $answers): array
    {
        $selling = $answers->of(SellingStep::KEY, SellingAnswers::class);
        if ($selling === null) {
            return $this->settings->current()->sellTo ?? [];
        }

        return $selling->consumers() ? $this->countriesOf($selling, $this->country($answers)) : [];
    }

    /** @return list<string> the countries of an answer; empty for everywhere */
    public function countriesOf(SellingAnswers $selling, ?string $home): array
    {
        return match (Regions::from($selling->regions)) {
            Regions::Home => $home === null ? [] : [$home],
            Regions::Eu => array_values(array_map(static fn($country): string => $country->code, array_filter($this->geography->countries(), static fn($country): bool => $country->inEu))),
            Regions::Europe => Regions::EUROPE,
            Regions::World => [],
            Regions::Listed => array_values(array_unique([...($home === null ? [] : [$home]), ...$selling->countries])),
        };
    }

    public function selling(SetupAnswers $answers): SellingAnswers
    {
        return $answers->of(SellingStep::KEY, SellingAnswers::class) ?? new SellingAnswers(SellingAnswers::CONSUMERS, 'world');
    }
}
