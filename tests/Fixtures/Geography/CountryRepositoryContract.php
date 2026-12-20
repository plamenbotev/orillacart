<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Geography;

use OrillaCart\Geography\Domain\Country;
use OrillaCart\Geography\Domain\CountryRepository;
use OrillaCart\Geography\Domain\State;
use OrillaCart\Tests\Fixtures\MappedKeys;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the countries does, the site's (the table the shop ships with) and the tests' alike (PLAN
 * 1160): the countries the tests lean on are as the shop knows them, with their states; all are listed by name, and
 * each one's states by name, as the database sorts them (letter case and accents aside); a country is found by its
 * code as the database compares it.
 */
abstract class CountryRepositoryContract extends TestCase
{
    /** The tests' countries, as the shop's table has them: alpha-3, name, in the EU, and some of their states. */
    private const array KNOWN = [
        'BG' => ['BGR', 'Bulgaria', true, []],
        'CA' => ['CAN', 'Canada', false, ['ON' => 'Ontario', 'QC' => 'Quebec']],
        'CH' => ['CHE', 'Switzerland', false, []],
        'DE' => ['DEU', 'Germany', true, []],
        'FR' => ['FRA', 'France', true, []],
        'GB' => ['GBR', 'United Kingdom', false, []],
        'GR' => ['GRC', 'Greece', true, []],
        'IT' => ['ITA', 'Italy', true, ['MI' => 'Milano', 'RM' => 'Roma']],
        'JP' => ['JPN', 'Japan', false, []],
        'US' => ['USA', 'United States', false, ['CA' => 'California', 'NY' => 'New York', 'TX' => 'Texas']],
    ];

    abstract protected function countries(): CountryRepository;

    public function testTheCountriesTheTestsLeanOnAreAsTheShopKnowsThem(): void
    {
        $countries = $this->countries();
        foreach (self::KNOWN as $code => [$alpha3, $name, $inEu, $states]) {
            $country = $countries->find($code);
            self::assertInstanceOf(Country::class, $country, $code);
            self::assertSame([$code, $alpha3, $name, $inEu], [$country->code, $country->alpha3, $country->name, $country->inEu]);
            foreach ($states as $state => $stateName) {
                self::assertSame($stateName, $country->state($state)?->name, "{$code}-{$state}");
            }
        }
    }

    public function testAllAreByNameAndTheirStatesByNameAsTheDatabaseSortsThem(): void
    {
        $all = $this->countries()->all();
        self::assertNotSame([], $all);

        $names = self::plain(array_map(static fn(Country $country): string => $country->name, $all));
        self::assertSame(self::sorted($names), $names);
        foreach ($all as $country) {
            $states = self::plain(array_map(static fn(State $state): string => $state->name, $country->states()));
            self::assertSame(self::sorted($states), $states, $country->code);
        }
    }

    public function testACountryIsFoundByItsCodeAsTheDatabaseComparesIt(): void
    {
        $countries = $this->countries();

        self::assertSame('DE', $countries->find('de')?->code, 'letter case aside');
        self::assertNull($countries->find('XX'));
        self::assertNull($countries->find(''));
    }

    /**
     * The names as the database sorts them, of those written in plain letters: how the tests' fold of accents
     * (MappedKeys) reads "Côte d'Ivoire" depends on the platform's iconv, so those are left out of the comparison.
     *
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function plain(array $names): array
    {
        return array_values(array_filter($names, static fn(string $name): bool => preg_match('/^[\x20-\x7e]*$/', $name) === 1));
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function sorted(array $names): array
    {
        usort($names, MappedKeys::order(...));

        return $names;
    }
}
