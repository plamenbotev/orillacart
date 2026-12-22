<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Translation\Words;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\Extension\WordyAddOn;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\TranslatableTypes;
use OrillaCart\Translations\Application\TranslationPackages;
use OrillaCart\Translations\Application\WordLists;
use OrillaCart\Translations\Domain\TranslationRepository;

/**
 * The words the test site's add-on holds (WordyAddOn), in the shop's translations table and on its Advanced screen
 * (PLAN 1313). wp-env has no Polylang or WPML, so the languages are the test's.
 */
final class AddOnWordsTest extends RestTestCase
{
    public function testTheShopKeepsTheTranslationsOfAnAddOnsWords(): void
    {
        $words = $this->words($shown = new FakeLanguages('de_DE'));
        try {
            $words->save(1, ['name' => ['de_DE' => 'Haarschnitt']]);

            self::assertSame(['Haarschnitt', null], [$words->text(1, 'name'), $words->text(2, 'name')]);
            self::assertSame(['name' => ['de_DE' => ['Haarschnitt']]], $words->translations(1));
            $shown->locale = 'en_US';
            self::assertNull($words->text(1, 'name'));
        } finally {
            $words->forget(1);
        }
        self::assertSame(['name' => ['de_DE' => ['']]], $words->translations(1));

        $this->expectException(Refused::class);
        $words->save(1, ['price' => ['de_DE' => 'x']]);
    }

    public function testTheShopsScreenReadsAndRefusesByRights(): void
    {
        $this->actAs('administrator');
        self::assertContains(['name' => 'test_service', 'label' => 'Test service'], $this->data($this->request('GET', '/words')), 'and not the script extensions, which have a screen of their own');
        self::assertNotContains(['name' => 'extension', 'label' => 'OrillaCart extension'], $this->data($this->request('GET', '/words')));
        self::assertSame(['things' => [['id' => 2, 'title' => 'Shave']], 'next' => null], $this->data($this->request('GET', '/words/test_service?after=1')));
        self::assertSame(['title' => 'Haircut', 'languages' => []], array_diff_key($this->data($this->request('GET', '/words/test_service/1')), ['words' => true]));
        self::assertSame(422, $this->request('PUT', '/words/test_service/1', ['translations' => ['price' => ['de_DE' => 'x']]], nonce: true)->get_status());
        self::assertSame([404, 404], [$this->request('GET', '/words/test_service/3')->get_status(), $this->request('GET', '/words/extension')->get_status()]);

        $this->actAs('subscriber');
        self::assertSame(403, $this->request('GET', '/words')->get_status());
    }

    private function words(FakeLanguages $shown): Words
    {
        $content = new ContentTranslations(SiteWiring::get(TranslationRepository::class), SiteWiring::get(TranslatableTypes::class), new FakeContentLanguages([new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch')]), $shown);

        return new WordLists($content, SiteWiring::get(TranslationPackages::class), SiteWiring::get(Transactions::class), SiteWiring::get(OnceKept::class), SiteWiring::get(Translations::class), SiteWiring::get(InstalledExtensions::class))->open(new WordyAddOn());
    }
}
