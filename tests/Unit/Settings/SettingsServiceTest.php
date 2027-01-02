<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Settings;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\Dto\SettingsView;
use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

final class SettingsServiceTest extends TestCase
{
    private SettingsRepository $repository;
    private FakeAuthorization $by;

    /** @var object{events: list<object>}&EventDispatcherInterface */
    private EventDispatcherInterface $dispatcher;

    protected function setUp(): void
    {
        $this->by = new FakeAuthorization(true, [Capability::SETTINGS]);
        $this->dispatcher = new class implements EventDispatcherInterface {
            /** @var list<object> */
            public array $events = [];

            public function dispatch(object $event): object
            {
                $this->events[] = $event;

                return $event;
            }
        };
        $this->repository = new class implements SettingsRepository {
            public ?StoreSettings $saved = null;

            public function load(): StoreSettings
            {
                return $this->saved ?? StoreSettings::defaults();
            }

            public function save(StoreSettings $settings): void
            {
                $this->saved = $settings;
            }
        };
    }

    public function testAShopThatNeverSavedRunsOnTheDefaults(): void
    {
        self::assertEquals(
            new SettingsView('EUR', 2, 'kg', 'cm', null, null, ['kg', 'g', 'lb', 'oz'], ['cm', 'm', 'mm', 'in'], currencyPositions: ['before', 'before_space', 'after', 'after_space']),
            $this->service()->current(),
        );
    }

    public function testUpdatingSavesAndAnnouncesTheChange(): void
    {
        $view = $this->service()->update(new UpdateSettings('USD', 0, 'lb', 'in', 'US', 'NY'));

        self::assertSame('USD', $view->currency);
        self::assertSame(0, $this->repository->load()->priceDecimals);
        self::assertCount(1, $this->dispatcher->events);
        $event = $this->dispatcher->events[0];
        self::assertInstanceOf(SettingsChanged::class, $event);
        self::assertSame('settings_changed', $event->hookName());
        [$now, $before] = $event->hookArguments();
        self::assertSame($this->repository->load()->values() + ['price_decimals' => 0], $now, 'every setting');
        self::assertSame(StoreSettings::defaults()->values() + ['price_decimals' => 2], $before);
    }

    public function testSavingTheSameValuesAnnouncesNothing(): void
    {
        $this->service()->update(new UpdateSettings('EUR', 2, 'kg', 'cm', null, null));

        self::assertSame([], $this->dispatcher->events);
    }

    public function testAmountsHaveTheCurrencysDecimalsOrFewer(): void
    {
        $decimals = fn(string $currency, ?int $fewer = null): array => [($view = $this->service()->update(new UpdateSettings($currency, $fewer, 'kg', 'cm', null, null)))->priceDecimals, $view->fewerDecimals, $view->currencyDecimals];

        self::assertSame([0, null, 0], $decimals('JPY'));
        self::assertSame([3, null, 3], $decimals('KWD'));
        self::assertSame([2, null, 2], $decimals('HUF', 2), 'the currency\'s own is no choice of fewer');
        self::assertSame([0, 0, 2], $decimals('HUF', 0));
        self::assertSame([0, null, 0], $decimals('JPY', 0));

        try {
            $decimals('JPY', 2);
            self::fail('Yen have no decimals.');
        } catch (RuleViolation $e) {
            self::assertSame(['orillacart_invalid_price_decimals', 'Amounts in JPY have at most 0 decimals.'], [$e->errorCode, $e->getMessage()]);
        }
    }

    /**
     * @return iterable<string, array{string, ?string, string}>
     */
    public static function badShopAddresses(): iterable
    {
        yield 'unknown country' => ['XX', null, 'orillacart_unknown_country'];
        yield 'state of another country' => ['US', 'ON', 'orillacart_unknown_state'];
        yield 'state in a country without states' => ['BG', 'CA', 'orillacart_unknown_state'];
    }

    #[DataProvider('badShopAddresses')]
    public function testTheShopAddressMustExist(string $country, ?string $state, string $errorCode): void
    {
        try {
            $this->service()->update(new UpdateSettings('EUR', 2, 'kg', 'cm', $country, $state));
            self::fail('The address was accepted.');
        } catch (RuleViolation $e) {
            self::assertSame($errorCode, $e->errorCode);
        }
        self::assertNull($this->repository->load()->shopCountry);
    }

    public function testAStateNeedsACountry(): void
    {
        $this->expectException(RuleViolation::class);

        $this->service()->update(new UpdateSettings('EUR', 2, 'kg', 'cm', null, 'CA'));
    }

    public function testHowPricesShowAndWhereTheShopSells(): void
    {
        $view = $this->service()->update(new UpdateSettings('USD', 2, 'lb', 'in', 'US', 'NY', ' 10001 ', '$', 'before', catalogOnly: true, hidePrices: true, sellTo: ['US', 'CA', 'US']));

        self::assertSame(['10001', '$', 'before', true, true, ['US', 'CA']], [$view->shopPostcode, $view->currencySign, $view->currencyPosition, $view->catalogOnly, $view->hidePrices, $view->sellTo]);
        self::assertTrue($this->repository->load()->sellsTo('CA'));
        self::assertFalse($this->repository->load()->sellsTo('BG'));

        foreach ([
            [new UpdateSettings('USD', 2, 'lb', 'in', null, null, sellTo: ['XX']), 'orillacart_unknown_country'],
            [new UpdateSettings('USD', 2, 'lb', 'in', null, null, currencySign: 'dollars!!'), 'orillacart_invalid_currency_sign'],
        ] as [$command, $code]) {
            try {
                $this->service()->update($command);
                self::fail('Refused: ' . $code);
            } catch (RuleViolation $e) {
                self::assertSame($code, $e->errorCode);
            }
        }
    }

    /**
     * Whether deleting the plugin also deletes the shop is a full manager's choice: whoever only changes settings
     * saves the rest, with that choice as it was or left out, and is refused whole when the request would change it.
     */
    public function testWhatDeletingThePluginRemovesIsAFullManagersToChange(): void
    {
        $this->by = new FakeAuthorization(true, [Capability::SETTINGS]);
        foreach ([true, false] as $saved) {
            $this->repository->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, removeDataOnUninstall: $saved));
            $announced = $this->dispatcher->events;
            try {
                $this->service()->update(new UpdateSettings('USD', 2, 'kg', 'cm', null, null, removeDataOnUninstall: !$saved));
                self::fail('Staff without the full right changed what deleting the plugin removes.');
            } catch (RuleViolation $e) {
                self::assertSame('orillacart_full_manager_only', $e->errorCode);
            }
            self::assertSame(['EUR', $saved, $announced], [$this->repository->load()->currency->code, $this->repository->load()->removeDataOnUninstall, $this->dispatcher->events], 'nothing of the request is saved');

            foreach ([null, $saved] as $asked) {
                $view = $this->service()->update(new UpdateSettings($asked === null ? 'USD' : 'GBP', 2, 'kg', 'cm', null, null, removeDataOnUninstall: $asked));
                self::assertSame([$asked === null ? 'USD' : 'GBP', $saved, $saved], [$this->repository->load()->currency->code, $this->repository->load()->removeDataOnUninstall, $view->removeDataOnUninstall]);
            }
        }

        $this->by = new FakeAuthorization(true, [Capability::MANAGE_SHOP]);
        self::assertTrue($this->service()->update(new UpdateSettings('EUR', 2, 'kg', 'cm', null, null, removeDataOnUninstall: true))->removeDataOnUninstall);
        self::assertTrue($this->service()->update(new UpdateSettings('EUR', 2, 'kg', 'cm', null, null))->removeDataOnUninstall, 'left out, it stays for a manager too');
        self::assertFalse($this->service()->update(new UpdateSettings('EUR', 2, 'kg', 'cm', null, null, removeDataOnUninstall: false))->removeDataOnUninstall);
        self::assertFalse($this->repository->load()->removeDataOnUninstall);
    }

    private function service(): SettingsService
    {
        return new SettingsService($this->repository, $this->dispatcher, new GeographyService(new InMemoryCountryRepository()), new ImmediateTransactions(), $this->by);
    }
}
