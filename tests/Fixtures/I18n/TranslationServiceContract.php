<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\I18n;

use OrillaCart\Shared\Domain\Text;
use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\Dto\TranslationPackage;
use OrillaCart\Translations\Application\TranslationService;
use PHPUnit\Framework\TestCase;

/**
 * What every translation service a site has does, WPML's and the tests' alike (PLAN 1160): a package's words come
 * back translated only once finished, by locale, a finished one that is the word itself too; a removed package's
 * translations go with it.
 */
abstract class TranslationServiceContract extends TestCase
{
    protected const string KIND_TITLE = 'OrillaCart carrier';

    /** A service the site has, in English (its default language), German and French. */
    abstract protected function service(): TranslationService;

    public function testAPackagesWordsComeBackOnlyOnceTranslatedByLocale(): void
    {
        $service = $this->service();
        $package = self::package();
        $service->register($package, self::KIND_TITLE);
        self::assertSame([], $service->translated($package, self::KIND_TITLE), 'nothing finished yet');

        $service->translate($package, $package->strings[0], 'de_DE', 'Abholung', self::KIND_TITLE);
        $service->translate($package, $package->strings[0], 'fr_FR', 'Pickup', self::KIND_TITLE);

        self::assertSame(['carrier:3:name' => ['de_DE' => 'Abholung', 'fr_FR' => 'Pickup']], $service->translated($package, self::KIND_TITLE), 'a finished translation that is the word itself is one; the address has none');
    }

    public function testARemovedPackagesTranslationsGoWithIt(): void
    {
        $service = $this->service();
        $package = self::package();
        $service->register($package, self::KIND_TITLE);
        $service->translate($package, $package->strings[0], 'de_DE', 'Abholung', self::KIND_TITLE);

        $service->remove('carrier', 3, self::KIND_TITLE);
        $service->register($package, self::KIND_TITLE);

        self::assertSame([], $service->translated($package, self::KIND_TITLE), 'the carrier made again starts with none');
    }

    private static function package(): TranslationPackage
    {
        return TranslationPackage::of('carrier', 3, 'Pickup', [
            new PackageString('carrier', 3, 'name', 'Pickup', Text::of('Name')),
            new PackageString('carrier', 3, 'pickup.shop.address', 'Main St 1', Text::of('Pickup place %s: address', 'The shop'), true),
        ]);
    }
}
