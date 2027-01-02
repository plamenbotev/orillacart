<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Application;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\Dto\SettingsView;
use OrillaCart\Settings\Application\Dto\ShopLocation;
use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Settings\Domain\CurrencyPosition;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\FreeItemsOnReturn;
use OrillaCart\Settings\Domain\GuestsAtUnpaidLimit;
use OrillaCart\Settings\Domain\ReportDay;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\Capability;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Use cases for the shop settings. Other areas read settings through current().
 */
final readonly class SettingsService
{
    public function __construct(
        private SettingsRepository $settings,
        private EventDispatcherInterface $events,
        private GeographyService $geography,
        private Transactions $transactions,
        private Authorization $authorization,
    ) {}

    public function current(): SettingsView
    {
        return SettingsView::fromSettings($this->settings->load());
    }

    /**
     * Whether deleting the plugin also deletes the shop's data is a full shop manager's choice alone, whoever else
     * may change settings and whichever way the change comes (the screen, the API, the assistant, the setup): asked
     * by another, a request that would change it is refused whole, and one that leaves it out or as it is saves the
     * rest.
     *
     * @throws RuleViolation when a value breaks a rule, such as a state outside the shop country
     */
    public function update(UpdateSettings $command): SettingsView
    {
        $kept = $this->settings->load()->removeDataOnUninstall;
        $removeData = $command->removeDataOnUninstall ?? $kept;
        if ($removeData !== $kept && !$this->authorization->isGranted(Capability::MANAGE_SHOP)) {
            throw new RuleViolation('Only a full shop manager chooses whether deleting the plugin also deletes the shop\'s data. Leave that choice as it is and save again, or ask a shop manager to change it.', 'orillacart_full_manager_only');
        }
        if ($command->shopCountry !== null) {
            $this->geography->require($command->shopCountry, $command->shopState);
        }
        if ($command->goodsFrom !== null) {
            $this->geography->require($command->goodsFrom, null);
        }
        if ($command->sellTo === []) {
            // An empty list names no country: everywhere is the field left out (PLAN 1141).
            throw new RuleViolation('Name at least one country to sell to, or leave the countries out to sell everywhere.', 'orillacart_invalid_sell_to');
        }
        $sellTo = array_values(array_unique($command->sellTo ?? []));
        foreach ($sellTo as $country) {
            $this->geography->require($country, null);
        }

        $current = new StoreSettings(
            new Currency($command->currency),
            $command->fewerDecimals,
            WeightUnit::from($command->weightUnit),
            DimensionUnit::from($command->dimensionUnit),
            $command->shopCountry,
            $command->shopState,
            $command->shopPostcode === null || trim($command->shopPostcode) === '' ? null : trim($command->shopPostcode),
            trim($command->currencySign),
            CurrencyPosition::from($command->currencyPosition),
            $command->catalogOnly,
            $command->hidePrices,
            $sellTo,
            $command->showLowestPrice,
            $removeData,
            $command->lowStockThreshold,
            $command->unpaidHoldDays,
            $command->returnDays,
            $command->minimumOrder === null || $command->minimumOrder === '' ? null : Money::of($command->minimumOrder),
            ReportDay::from($command->reportDay),
            FreeItemsOnReturn::from($command->freeItemsOnReturn),
            $command->historyDays,
            $command->unpaidOrdersEach,
            GuestsAtUnpaidLimit::from($command->guestsAtUnpaidLimit),
            $command->refuseWithoutMaker,
            $command->goodsFrom,
        );

        // The settings and what changing them sets off (the catalog's and the carriers' measures converted to a new
        // unit, PLAN 1136) in one transaction, the settings read in it: a failure halfway leaves the unit as it was
        // and nothing converted, and saving again does it all. The settings are saved last, so a refusal never
        // leaves the new unit in WordPress's cache of options.
        $this->transactions->run(function () use ($current): void {
            $previous = $this->settings->load();
            if (!$current->equals($previous)) {
                $this->events->dispatch(new SettingsChanged($previous, $current));
                $this->settings->save($current);
            }
        });

        return SettingsView::fromSettings($current);
    }

    /**
     * Where the shop sells from, its currency and units, the other settings as they are. A new currency starts
     * with its own decimals.
     *
     * @throws RuleViolation
     */
    public function locate(ShopLocation $location): SettingsView
    {
        return $this->update(UpdateSettings::keeping($this->current())->locatedAt($location));
    }

    /**
     * The countries the shop sells to, null for every country (an empty list is refused); the other settings as
     * they are.
     *
     * @param list<string>|null $countries
     *
     * @throws RuleViolation
     */
    public function sellTo(?array $countries): SettingsView
    {
        return $this->update(UpdateSettings::keeping($this->current())->sellingTo($countries));
    }

    /**
     * The rules for selling to consumers: days to return, and showing a discount's lowest price of the last 30
     * days; the other settings as they are.
     *
     * @throws RuleViolation
     */
    public function consumerRules(?int $returnDays, bool $showLowestPrice): SettingsView
    {
        return $this->update(UpdateSettings::keeping($this->current())->withConsumerRules($returnDays, $showLowestPrice));
    }
}
