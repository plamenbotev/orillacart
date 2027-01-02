<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Setup;

use OrillaCart\Catalog\Application\Dto\SaveProduct;
use OrillaCart\Catalog\Application\Dto\UploadDownload;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\Dto\UpdateLegalSettings;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Setup\Application\Check\CountryNames;
use OrillaCart\Setup\Application\Check\LegalReadiness;
use OrillaCart\Setup\Application\Dto\Readiness;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LegalReadinessTest extends TestCase
{
    private const array ABROAD = ['legal.withdrawal_abroad', 'legal.withdrawal_form_abroad', 'legal.button_abroad'];

    /**
     * @param list<string> $sellTo
     * @param list<string> $advised
     */
    #[DataProvider('shops')]
    public function testTheLawWhereTheShopSellsIsAdviceBesideThatOfItsOwnCountry(string $country, array $sellTo, array $advised, ?string $named): void
    {
        $found = $this->check($this->shop($country, $sellTo));

        $abroad = array_filter($found, static fn(Readiness $one): bool => \in_array($one->key, self::ABROAD, true));
        self::assertSame($advised, array_values(array_map(static fn(Readiness $one): string => $one->key, $abroad)));
        foreach ($abroad as $one) {
            self::assertFalse($one->stops, 'the shop alone knows whether it turns to consumers there');
            if ($named !== null) {
                self::assertStringContainsString($named, (string) $one->message);
            }
        }
    }

    /** @return iterable<string, array{string, list<string>, list<string>, ?string}> */
    public static function shops(): iterable
    {
        yield 'a US shop that sells everywhere' => ['US', [], self::ABROAD, 'countries'];
        yield 'a US shop that sells at home' => ['US', ['US'], [], null];
        yield 'a US shop that sells to Germany' => ['US', ['US', 'DE'], self::ABROAD, 'Germany'];
        yield 'a US shop that sells to the UK, which asks for no page to withdraw on' => ['US', ['US', 'GB'], ['legal.withdrawal_abroad', 'legal.button_abroad'], null];
        yield 'a UK shop that sells to Germany: its own law asks for the rest' => ['GB', ['GB', 'DE'], ['legal.withdrawal_form_abroad'], 'Germany'];
        yield 'a German shop, told what stops it by its own law' => ['DE', [], [], null];
    }

    public function testAShopThatHasWhatTheLawAbroadAsksIsNotAdvised(): void
    {
        $shop = $this->shop('US', ['US', 'DE']);
        $shop->legal->update(new UpdateLegalSettings(withdrawal: 1, withdrawalForm: 2, orderButton: 'buy_now'));
        $shop->legalRecords->published = [1 => ['title' => 'Right of withdrawal', 'html' => ''], 2 => ['title' => 'Withdraw', 'html' => '']];

        self::assertSame([], array_intersect(self::ABROAD, array_column($this->check($shop), 'key')));
    }

    /** PLAN 1529: a shop whose terms were its checkout page and whose withdrawal link led to the blog was "ready". */
    public function testAPublishedPageThatIsSomethingElseStopsTheShop(): void
    {
        $shop = $this->shop('DE', []);
        $shop->legal->update(new UpdateLegalSettings(terms: 1, withdrawal: 2, legalNotice: 3, withdrawalForm: 4));
        $shop->legalRecords->published = array_fill_keys([1, 2, 3, 4], ['title' => 'Page', 'html' => '']);
        $shop->legalPageFaults->inUse = [1];
        $shop->legalPageFaults->samples = [3];
        $shop->legalPageFaults->withoutForm = [2, 4];

        $wrong = array_filter($this->check($shop), static fn(Readiness $one): bool => str_starts_with($one->key, 'legal.page.'));

        self::assertSame([
            'legal.page.terms' => 'The page chosen for "Terms of sale" is the shop\'s own (products, cart, checkout or account) or the blog\'s. Choose a page of its own.',
            'legal.page.withdrawal_form' => 'The page chosen for "Withdraw from contract" has no form to withdraw with. Put the block "Withdraw from contract" on it.',
            'legal.page.legal_notice' => 'The page chosen for "Legal notice" is still the sample page WordPress made. Write it, or choose another.',
        ], array_combine(array_column($wrong, 'key'), array_map(static fn(Readiness $one): string => (string) $one->message, $wrong)));
        self::assertSame([true], array_values(array_unique(array_column($wrong, 'stops'))));
    }

    public function testAPageTheSiteUsesForSomethingElseIsRefusedAsALegalPage(): void
    {
        $shop = $this->shop('DE', []);
        $shop->legalPageFaults->inUse = [2];
        $shop->legalPageFaults->samples = [3];
        $shop->legal->update(new UpdateLegalSettings(terms: 3));

        try {
            $shop->legal->update(new UpdateLegalSettings(terms: 2));
            self::fail('the cart\'s page is not the terms of sale');
        } catch (RuleViolation $e) {
            self::assertSame('orillacart_legal_page_in_use', $e->errorCode);
        }
        self::assertSame(3, $shop->legal->current()->terms, 'as it was; a page still to be written may be chosen');
    }

    public function testAPageBuyersCannotReadIsRefusedAsALegalPage(): void
    {
        $shop = $this->shop('DE', []);
        $shop->legalPageFaults->closed = [2];
        $shop->legal->update(new UpdateLegalSettings(terms: 3));

        try {
            $shop->legal->update(new UpdateLegalSettings(terms: 2, withdrawal: 3));
            self::fail('a page with a password would be mailed to every buyer');
        } catch (RuleViolation $e) {
            self::assertSame('orillacart_legal_page_closed', $e->errorCode);
        }
        self::assertSame([3, null], [$shop->legal->current()->terms, $shop->legal->current()->withdrawal], 'as it was');
    }

    public function testAShopOfDownloadsIsAdvisedToAskTheirBuyers(): void
    {
        $shop = $this->shop('US', ['US', 'DE']);
        $file = static fn(int $product): mixed => $shop->downloadFiles->add($product, new UploadDownload(TemporaryPrivateFiles::upload('the guide'), 'guide.pdf'));
        $advised = fn(): bool => \in_array('legal.downloads', array_column($this->check($shop), 'key'), true);
        $shop->content->add(20, 'Book with its e-book');
        $shop->products->save(20, new SaveProduct('8'));
        $file(20);
        self::assertFalse($advised(), 'goods keep the right to withdraw whatever is agreed');

        $shop->content->add(21, 'E-book');
        $shop->products->save(21, new SaveProduct('8', 'virtual'));
        $file(21);
        self::assertTrue($advised());

        $shop->legal->update(new UpdateLegalSettings(askDownloadsNow: true));
        self::assertFalse($advised());
    }

    /** @param list<string> $sellTo */
    private function shop(string $country, array $sellTo): TestShop
    {
        $shop = new TestShop();
        $shop->settings->save(new StoreSettings(new Currency('EUR'), 2, WeightUnit::Kilogram, DimensionUnit::Centimetre, $country, sellTo: $sellTo));

        return $shop;
    }

    /** @return list<Readiness> */
    private function check(TestShop $shop): array
    {
        return new LegalReadiness($shop->legal, $shop->settingsService, new CountryNames(new GeographyService(new InMemoryCountryRepository())), $shop->productRecords, $shop->clock)->check();
    }
}
