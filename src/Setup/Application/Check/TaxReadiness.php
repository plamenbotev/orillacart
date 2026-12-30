<?php

declare(strict_types=1);

namespace OrillaCart\Setup\Application\Check;

use OrillaCart\Geography\Application\Dto\CountryView;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Setup\Application\Dto\Readiness;
use OrillaCart\Setup\Application\ReadinessCheck;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Tax\Application\ImportSchemes;
use OrillaCart\Tax\Application\TaxGroupService;
use OrillaCart\Tax\Application\TaxSettingsService;
use OrillaCart\Tax\Domain\TaxBasis;

/**
 * Tax decided: a default group with a rate for the shop's own country, or taxes by the shop's address with none,
 * as a small business charges none; and a rate for each other country whose own rates its sales go by, which is
 * advice, as the shop alone knows where it must charge. A tax service charges what the shop's rates leave out.
 */
final readonly class TaxReadiness implements ReadinessCheck
{
    public function __construct(
        private TaxSettingsService $tax,
        private TaxGroupService $groups,
        private SettingsService $settings,
        private GeographyService $geography,
        private CountryNames $names,
        private ImportSchemes $imports,
    ) {}

    public function check(): array
    {
        $tax = $this->tax->current();
        $country = $this->settings->current()->shopCountry;
        if ($tax->provider !== null || $country === null) {
            return [];
        }
        if ($tax->defaultGroupId === null) {
            return $tax->basis === 'shop_address' ? [] : [Readiness::stop('tax.none', Text::of('No tax group is the default, so products charge no tax. Run the setup\'s tax step, or choose one in Tax.'), 'tax')];
        }
        $group = $this->groups->group($tax->defaultGroupId);
        $rated = array_column($group->rates, 'country');
        $found = [];
        if (!\in_array($country, $rated, true)) {
            $found[] = Readiness::advice('tax.home', Text::of('The default tax group "%1$s" has no rate for %2$s, where the shop sells from.', $group->name, $country), 'tax');
        }
        $missing = array_values(array_diff($this->taxedAbroad($country, TaxBasis::from($tax->basis)), $rated));
        if ($missing !== []) {
            $found[] = Readiness::advice('tax.abroad', Text::of('The shop also sells to %1$s, for which the default tax group "%2$s" has no rate: those orders are charged no tax. Add a rate if the shop must charge it there.', $this->names->of($missing), $group->name), 'tax');
        }
        $twice = $this->imports->taxedTwice($this->ratedAbroad($country, TaxBasis::from($tax->basis), $rated));
        if ($twice !== []) {
            $found[] = Readiness::advice('tax.import', Text::of('Goods sent to %s cross a customs border, and the shop charges that country\'s tax with no import scheme listed: customers may pay it again on delivery. If you are registered under an import scheme there, such as IOSS in the EU, enter your number in Tax. If you are not registered there at all, take the rate off.', $this->names->of($twice)), 'tax');
        }

        return $found;
    }

    /**
     * The other countries the shop sells to and has a rate for, where its taxes go by the customer's address.
     *
     * @param list<string> $rated
     *
     * @return list<string>
     */
    private function ratedAbroad(string $home, TaxBasis $basis, array $rated): array
    {
        if (!\in_array($basis, [TaxBasis::ShippingAddress, TaxBasis::BillingAddress], true)) {
            return [];
        }
        $shop = $this->settings->current();

        return array_values(array_unique(array_filter($rated, static fn(string $code): bool => $code !== $home && $shop->sellsTo($code))));
    }

    /**
     * The other countries whose own rates the shop's sales go by. A shop in the EU charges tax inside it and none on
     * an export; one elsewhere is asked only about countries it names, as it cannot owe tax all over the world.
     *
     * @return list<string>
     */
    private function taxedAbroad(string $home, TaxBasis $basis): array
    {
        if ($basis === TaxBasis::ShopAddress || $basis === TaxBasis::EuOrigin) {
            return [];
        }
        $shop = $this->settings->current();
        $inEu = $basis === TaxBasis::EuDestination || $this->geography->locate($home, null)?->inEu === true;
        if (!$inEu && $shop->sellTo === null) {
            return [];
        }
        $countries = array_filter($this->geography->countries(), static fn(CountryView $one): bool => $one->code !== $home && $shop->sellsTo($one->code) && (!$inEu || $one->inEu));

        return array_values(array_map(static fn(CountryView $one): string => $one->code, $countries));
    }
}
