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
use OrillaCart\Shared\Persistence\Transactions;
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
    ) {}

    public function current(): SettingsView
    {
        return SettingsView::fromSettings($this->settings->load());
    }

    /**
     * @throws RuleViolation when a value breaks a rule, such as a state outside the shop country
     */
    public function update(UpdateSettings $command): SettingsView
    {
        if ($command->shopCountry !== null) {
            $this->geography->require($command->shopCountry, $command->shopState);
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
            $command->removeDataOnUninstall,
            $command->lowStockThreshold,
            $command->unpaidHoldDays,
            $command->returnDays,
            $command->minimumOrder === null || $command->minimumOrder === '' ? null : Money::of($command->minimumOrder),
            ReportDay::from($command->reportDay),
            FreeItemsOnReturn::from($command->freeItemsOnReturn),
            $command->historyDays,
            $command->unpaidOrdersEach,
            GuestsAtUnpaidLimit::from($command->guestsAtUnpaidLimit),
        );

        // The settings and what changing them sets off (the catalog's and the carriers' measures converted to a new
        // unit, PLAN 1136) in one transaction, the settings read in it: a failure halfway leaves the unit as it was
        // and nothing converted, and saving again does it all. The settings are saved last, so a refusal never
        // leaves the new unit in WordPress's cache of options.
        $this->transactions->runRetrying(function () use ($current): void {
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
        $current = $this->current();

        return $this->update(new UpdateSettings(
            $location->currency,
            $location->currency === $current->currency ? $current->fewerDecimals : null,
            $location->weightUnit,
            $location->dimensionUnit,
            $location->country,
            $location->state,
            $location->postcode,
            $location->currencySign,
            $location->currencyPosition,
            $current->catalogOnly,
            $current->hidePrices,
            $current->sellTo,
            $current->showLowestPrice,
            $current->removeDataOnUninstall,
            $current->lowStockThreshold,
            $current->unpaidHoldDays,
            $current->returnDays,
            $current->minimumOrder,
            $current->reportDay,
            $current->freeItemsOnReturn,
            $current->historyDays,
            $current->unpaidOrdersEach,
            $current->guestsAtUnpaidLimit,
        ));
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
        $current = $this->current();

        return $this->update(new UpdateSettings(
            $current->currency,
            $current->fewerDecimals,
            $current->weightUnit,
            $current->dimensionUnit,
            $current->shopCountry,
            $current->shopState,
            $current->shopPostcode,
            $current->currencySign,
            $current->currencyPosition,
            $current->catalogOnly,
            $current->hidePrices,
            $countries,
            $current->showLowestPrice,
            $current->removeDataOnUninstall,
            $current->lowStockThreshold,
            $current->unpaidHoldDays,
            $current->returnDays,
            $current->minimumOrder,
            $current->reportDay,
            $current->freeItemsOnReturn,
            $current->historyDays,
            $current->unpaidOrdersEach,
            $current->guestsAtUnpaidLimit,
        ));
    }


    /**
     * The rules for selling to consumers: days to return, and showing a discount's lowest price of the last 30
     * days; the other settings as they are.
     *
     * @throws RuleViolation
     */
    public function consumerRules(?int $returnDays, bool $showLowestPrice): SettingsView
    {
        $current = $this->current();

        return $this->update(new UpdateSettings(
            $current->currency,
            $current->fewerDecimals,
            $current->weightUnit,
            $current->dimensionUnit,
            $current->shopCountry,
            $current->shopState,
            $current->shopPostcode,
            $current->currencySign,
            $current->currencyPosition,
            $current->catalogOnly,
            $current->hidePrices,
            $current->sellTo,
            $showLowestPrice,
            $current->removeDataOnUninstall,
            $current->lowStockThreshold,
            $current->unpaidHoldDays,
            $returnDays,
            $current->minimumOrder,
            $current->reportDay,
            $current->freeItemsOnReturn,
            $current->historyDays,
            $current->unpaidOrdersEach,
            $current->guestsAtUnpaidLimit,
        ));
    }
}
