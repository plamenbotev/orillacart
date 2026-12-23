<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

use OrillaCart\Extension\Settings;
use OrillaCart\Extension\TestsSettings;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\PostcodePattern;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Extension\HeldSettings;
use OrillaCart\Shared\Extension\SettingsTestView;
use OrillaCart\Shared\Extension\SettingValues;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Application\Dto\CarrierTexts;
use OrillaCart\Shipping\Application\Dto\CarrierView;
use OrillaCart\Shipping\Application\Dto\SaveCarrier;
use OrillaCart\Shipping\Application\Dto\SavePickupLocation;
use OrillaCart\Shipping\Application\Dto\SaveRange;
use OrillaCart\Shipping\Application\Dto\SaveShippingRate;
use OrillaCart\Shipping\Application\Dto\SortCarriers;
use OrillaCart\Shipping\Application\Dto\TestShippingSettings;
use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\CarrierNotFound;
use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Shipping\Domain\DeliveryWindow;
use OrillaCart\Shipping\Domain\Measure;
use OrillaCart\Shipping\Domain\PickupLocation;
use OrillaCart\Shipping\Domain\Range;
use OrillaCart\Shipping\Domain\RateDetails;
use OrillaCart\Shipping\Domain\RateDraft;
use OrillaCart\Shipping\Domain\Region;
use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;
use OrillaCart\Tax\Application\TaxGroupService;
use OrillaCart\Translations\Application\TranslationPackages;
use OrillaCart\Translations\Domain\TranslationRuleViolation;

/**
 * Use cases for carriers and their rates, as the Shipping admin screen runs them.
 */
final readonly class CarrierService
{
    public function __construct(
        private CarrierRepository $carriers,
        private GeographyService $geography,
        private TaxGroupService $taxGroups,
        private ShippingClassRepository $classes,
        private ShippingMethods $methods,
        private ShippingTexts $texts,
        private Transactions $transactions,
        private TranslationPackages $packages,
    ) {}

    /**
     * @return list<CarrierView> in checkout order
     */
    public function carriers(): array
    {
        $carriers = $this->carriers->all();
        $texts = $this->texts->of($carriers);

        return array_map(fn(Carrier $carrier): CarrierView => $this->view($carrier, $texts[$carrier->id()] ?? null), $carriers);
    }

    /**
     * @throws CarrierNotFound
     */
    public function carrier(int $id): CarrierView
    {
        $carrier = $this->get($id);

        return $this->view($carrier, $this->texts->of([$carrier])[$id] ?? null);
    }

    /**
     * @throws ShippingRuleViolation
     * @throws TranslationRuleViolation
     */
    public function create(SaveCarrier $command): CarrierView
    {
        $texts = $this->texts->check($command);
        $carrier = new Carrier($command->name, $command->active, $command->position ?? 1 + max([0, ...array_map(static fn(Carrier $other): int => $other->position(), $this->carriers->all())]));
        $this->price($carrier, $command);
        $carrier->scheduleDeliveries($command->deliverySchedule?->toSchedule());
        $carrier->takeDeliveryDays(self::window($command));
        $carrier->keepClassesToTheirRates($command->classesKeptToTheirRates);

        return $this->save($carrier, $texts, [], []);
    }

    /**
     * @throws CarrierNotFound
     * @throws ShippingRuleViolation
     * @throws TranslationRuleViolation
     */
    public function update(int $id, SaveCarrier $command): CarrierView
    {
        $texts = $this->texts->check($command);
        $carrier = $this->get($id);
        $ratesBefore = ShippingTexts::rateIds($carrier);
        $placesBefore = ShippingTexts::placeIds($carrier);
        $carrier->rename($command->name);
        $carrier->activate($command->active);
        $carrier->moveTo($command->position ?? $carrier->position());
        $this->price($carrier, $command);
        $carrier->scheduleDeliveries($command->deliverySchedule?->toSchedule());
        $carrier->takeDeliveryDays(self::window($command));
        $carrier->keepClassesToTheirRates($command->classesKeptToTheirRates);

        return $this->save($carrier, $texts, $ratesBefore, $placesBefore);
    }

    /**
     * Puts them in the order given; those it leaves out follow, in theirs.
     *
     * @return list<CarrierView> in checkout order
     *
     * @throws CarrierNotFound
     */
    public function sort(SortCarriers $command): array
    {
        $given = array_map($this->get(...), $command->carrierIds);
        $rest = array_filter($this->carriers->all(), static fn(Carrier $carrier): bool => !\in_array($carrier->id(), $command->carrierIds, true));
        $this->transactions->run(function () use ($given, $rest): void {
            foreach ([...$given, ...array_values($rest)] as $index => $carrier) {
                if ($carrier->position() !== $index + 1) {
                    $carrier->moveTo($index + 1);
                    $this->carriers->save($carrier);
                }
            }
        });

        return $this->carriers();
    }

    /**
     * Tries a shipping method's settings at the courier, for a method that can (TestsSettings); nothing is saved.
     *
     * @throws CarrierNotFound
     * @throws ShippingRuleViolation for a method that cannot test its settings, or settings that are not valid
     */
    public function test(string $methodId, TestShippingSettings $command): SettingsTestView
    {
        $method = $this->methods->get($methodId);
        if (!$method instanceof TestsSettings) {
            throw new ShippingRuleViolation('%s cannot test its settings.', 'orillacart_shipping_method_untestable', values: [$method->name()]);
        }
        $carrier = $command->carrierId === null ? null : $this->get($command->carrierId);
        $saved = ShippingMethods::settings($method, $carrier)?->all() ?? [];
        $problem = $method->test(new Settings(SettingValues::accept($method->settings(), $saved, $command->settings, $method->name())));

        return new SettingsTestView($problem === null, $problem);
    }

    /** Extension\SavedSettings::forget(), for the carriers. */
    public function forgetSettingsOf(string $holder): void
    {
        $this->transactions->run(function () use ($holder): void {
            foreach ($this->carriers->all() as $carrier) {
                if ($carrier->method() !== null && $carrier->methodSettingsHolder() === $holder) {
                    $carrier->forgetMethodSettings();
                    $this->carriers->save($carrier);
                }
            }
        });
    }

    /**
     * Orders keep the carrier's and rate's names, so removing a carrier never changes a placed order.
     *
     * @throws CarrierNotFound
     */
    public function delete(int $id): void
    {
        $carrier = $this->get($id);
        $this->transactions->run(function () use ($carrier): void {
            $this->texts->forget($carrier);
            $this->carriers->remove($carrier);
        });
        $this->packages->removed(CarrierPackages::KIND, $id);
    }

    /**
     * The carrier and its words' translations together, or neither.
     *
     * @param array{array<string, array<string, string>>, list<?array<string, array<string, string>>>} $texts
     * @param list<int>                                                                                $ratesBefore
     * @param list<string>                                                                             $placesBefore
     */
    private function save(Carrier $carrier, array $texts, array $ratesBefore, array $placesBefore): CarrierView
    {
        $this->transactions->run(function () use ($carrier, $texts, $ratesBefore, $placesBefore): void {
            $this->carriers->save($carrier);
            $this->texts->write($texts, $carrier, $ratesBefore, $placesBefore);
        });
        $this->packages->changed(CarrierPackages::KIND, $carrier->id());

        return $this->view($carrier, $this->texts->of([$carrier])[$carrier->id()] ?? null);
    }

    /**
     * The carrier's own rates, the method that prices it with its settings, or its pickup places.
     *
     * @throws ShippingRuleViolation
     * @throws RuleViolation         for settings the method does not declare, or of the wrong kind
     */
    private function price(Carrier $carrier, SaveCarrier $command): void
    {
        if ($command->pickupLocations !== []) {
            if ($command->method !== null || $command->rates !== []) {
                throw new ShippingRuleViolation('The shop\'s own pickup has no rates and no shipping method.', 'orillacart_method_carrier_rates');
            }
            $carrier->offerPickup(
                array_map(static fn(SavePickupLocation $location): PickupLocation => new PickupLocation($location->id, $location->name, $location->address, $location->hours, Money::of($location->fee)), $command->pickupLocations),
                $command->methodTaxable,
                $this->taxGroup($command->methodTaxGroupId),
            );

            return;
        }
        $carrier->offerPickup([]);
        if ($command->method === null) {
            $carrier->useMethod(null);
            $carrier->replaceRates($this->drafts($command->rates));

            return;
        }
        if ($command->rates !== []) {
            throw new ShippingRuleViolation('A carrier whose shipping method prices it has no rates of its own.', 'orillacart_method_carrier_rates');
        }
        $method = $this->methods->get($command->method);
        $saved = ShippingMethods::settings($method, $carrier)?->all() ?? [];
        $settings = SettingValues::accept($method->settings(), $saved, $command->methodSettings, $method->name());
        $missing = $command->active ? new Settings($settings)->missing($method->settings()) : null;
        if ($missing !== null) {
            throw new ShippingRuleViolation('%1$s needs "%2$s" before the carrier can be turned on.', 'orillacart_shipping_method_incomplete', values: [$method->name(), $missing->label]);
        }
        $carrier->useMethod($command->method, $settings, $command->methodTaxable, $this->taxGroup($command->methodTaxGroupId));
        $carrier->holdMethodSettingsFor(HeldSettings::holder($method));
    }

    private function view(Carrier $carrier, ?CarrierTexts $texts): CarrierView
    {
        $method = $carrier->method() === null ? null : $this->methods->find($carrier->method());

        return CarrierView::fromCarrier($carrier, $method?->settings() ?? [], $texts);
    }

    /** The working days it takes; one of the two alone is both. */
    private static function window(SaveCarrier $command): ?DeliveryWindow
    {
        if ($command->deliveryMinDays === null && $command->deliveryMaxDays === null) {
            return null;
        }

        return new DeliveryWindow($command->deliveryMinDays ?? $command->deliveryMaxDays ?? 0, $command->deliveryMaxDays ?? $command->deliveryMinDays ?? 0);
    }

    private function get(int $id): Carrier
    {
        return $this->carriers->find($id) ?? throw new CarrierNotFound($id);
    }

    /**
     * @param list<SaveShippingRate> $rates
     *
     * @return list<RateDraft>
     */
    private function drafts(array $rates): array
    {
        return array_map(fn(SaveShippingRate $rate): RateDraft => new RateDraft($rate->id, new RateDetails(
            $rate->name,
            Money::of($rate->price),
            $rate->perItem,
            array_map($this->region(...), $rate->regions),
            self::range($rate->weight),
            self::range($rate->volume),
            self::range($rate->length),
            self::range($rate->width),
            self::range($rate->height),
            self::range($rate->subtotal),
            $rate->taxable,
            $this->taxGroup($rate->taxGroupId),
            array_map($this->shippingClass(...), $rate->shippingClasses),
            array_map(PostcodePattern::of(...), $rate->postcodes),
            array_map($this->region(...), $rate->excludedRegions),
            array_map(PostcodePattern::of(...), $rate->excludedPostcodes),
            self::range($rate->items),
        )), $rates);
    }

    private function region(string $code): Region
    {
        $region = Region::of($code);
        $this->geography->require($region->country, $region->state);

        return $region;
    }

    private function taxGroup(?int $id): ?int
    {
        if ($id !== null && !$this->taxGroups->exists($id)) {
            throw new ShippingRuleViolation('There is no tax group %d.', 'orillacart_unknown_tax_group', values: [$id]);
        }

        return $id;
    }

    private function shippingClass(int $id): int
    {
        if ($id !== ShippingClass::NONE && $this->classes->find($id) === null) {
            throw new ShippingRuleViolation('There is no shipping class %d.', 'orillacart_unknown_shipping_class', values: [$id]);
        }

        return $id;
    }

    private static function range(?SaveRange $range): Range
    {
        return $range === null ? Range::any() : new Range(Measure::of($range->min), $range->max === null ? null : Measure::of($range->max));
    }

    /** The shop measures in other units now: every rate's ranges converted, so each takes the parcels it took. */
    public function convertMeasures(float $weightFactor, float $lengthFactor): void
    {
        $this->transactions->run(function () use ($weightFactor, $lengthFactor): void {
            foreach ($this->carriers->all() as $carrier) {
                $carrier->measuredIn($weightFactor, $lengthFactor);
                $this->carriers->save($carrier);
            }
        });
    }
}
