<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Search;

use OrillaCart\Catalog\Application\ProductLookup;
use OrillaCart\Search\Application\CatalogSearch;
use OrillaCart\Search\Application\CategoryTranslations;
use OrillaCart\Search\Application\Dto\SaveSearchFilter;
use OrillaCart\Search\Application\Dto\SearchFilterView;
use OrillaCart\Search\Application\SearchFilters;
use OrillaCart\Search\Application\ShopSearch;
use OrillaCart\Search\Domain\CategoryFilters;
use OrillaCart\Search\Domain\SearchFilter;
use OrillaCart\Search\Domain\SearchRuleViolation;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\Checkout\TestShop;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Search\InMemoryCategoryFilters;
use OrillaCart\Tests\Fixtures\Search\InMemorySearchFilters;
use PHPUnit\Framework\TestCase;

/**
 * Clothing (10) holds Shirts (11); Lamps (20) stands apart. The shop offers Colour, Size and Wattage.
 */
final class FiltersByCategoryTest extends TestCase
{
    private InMemorySearchFilters $repository;
    private InMemoryCategoryFilters $categories;
    private ShopSearch $search;
    private SearchFilters $filters;
    private TestShop $shop;

    protected function setUp(): void
    {
        $this->shop = $shop = new TestShop();
        // The shop's: the filters' translations are written in the same transactions as the filters.
        $transactions = $shop->transactions;
        $this->repository = new InMemorySearchFilters();
        $this->repository->transactions = $transactions;
        $transactions->run(function (): void {
            $this->repository->save(new SearchFilter('Colour', 'colour', ['Colour'], 1));
            $this->repository->save(new SearchFilter('Size', 'size', ['Size'], 2));
            $this->repository->save(new SearchFilter('Wattage', 'wattage', ['Wattage'], 3));
        });
        $this->categories = new InMemoryCategoryFilters();
        $this->categories->transactions = $transactions;
        $this->search = new ShopSearch(self::createStub(CatalogSearch::class), $this->repository, $this->categories, $shop->contentLanguages);
        $this->filters = new SearchFilters($this->repository, new ProductLookup($shop->productRecords, $shop->content), $this->categories, $shop->contentTranslations, $transactions, $shop->translationPackages);
    }

    public function testACategoryWithoutAChoiceOffersEveryFilterInTheShopsOrder(): void
    {
        self::assertSame(['colour', 'size', 'wattage'], $this->keys(null));
        self::assertSame(['colour', 'size', 'wattage'], $this->keys(11, 10));
        self::assertNull($this->filters->chosenIn(10));
    }

    public function testACategoryOffersOnlyTheFiltersItChoseInItsOrderAndThoseBelowItTheSame(): void
    {
        $this->filters->choose(10, [2, 1, 999]);

        self::assertSame(['size', 'colour'], $this->keys(10), 'an unknown filter is left out');
        self::assertSame([2, 1], $this->filters->chosenIn(10));
        self::assertSame(['size', 'colour'], $this->keys(11, 10), 'shirts choose nothing: clothing\'s');
        self::assertSame(['colour', 'size', 'wattage'], $this->keys(20), 'lamps: the shop\'s');

        $this->filters->choose(11, []);
        self::assertSame([], $this->keys(11, 10), 'shirts offer none');
        $this->filters->choose(11, null);
        $this->filters->choose(10, null);
        self::assertSame(['colour', 'size', 'wattage'], $this->keys(11, 10), 'back to the shop\'s');
    }

    public function testAChoiceHoldsForTheCategoryInEveryLanguage(): void
    {
        // Lamps (10) and its German translation Lampen (20), as Polylang or WPML link them.
        $translations = new class implements CategoryTranslations {
            public function of(int $categoryId): array
            {
                return match ($categoryId) {
                    10 => [10, 20],
                    20 => [20, 10],
                    default => [$categoryId],
                };
            }
        };
        $search = new ShopSearch(self::createStub(CatalogSearch::class), $this->repository, $this->categories, $this->shop->contentLanguages, $translations);
        $filters = new SearchFilters($this->repository, new ProductLookup($this->shop->productRecords, $this->shop->content), $this->categories, $this->shop->contentTranslations, $this->repository->transactions ?? new ImmediateTransactions(), $this->shop->translationPackages, $translations);
        $keys = static fn(?int $category, int ...$above): array => array_map(static fn(SearchFilterView $filter): string => $filter->key, $search->filters($category, array_values($above)));

        $filters->choose(10, [2]);
        self::assertSame(['size'], $keys(20), 'the German page offers what was chosen for Lamps');
        self::assertSame(['size'], $keys(21, 20), 'and so does a category below it');
        self::assertSame([2], $filters->chosenIn(20), 'its edit screen shows the choice');

        $filters->choose(20, [3, 1]);
        self::assertSame(['wattage', 'colour'], $keys(10), 'a choice made in German replaces it in every language');
        self::assertSame([3, 1], $filters->chosenIn(10));
    }

    public function testAFilterLabelIsSavedInTheSitesOtherLanguagesAndGoesWithIt(): void
    {
        $this->shop->contentLanguages->languages = [new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch')];

        $filter = $this->filters->create(new SaveSearchFilter('Fit', 'fit', ['Fit'], translations: ['de_DE' => 'Größe']));
        self::assertSame(['de_DE' => 'Größe'], $filter->translations);
        $kept = $this->filters->update($filter->id, new SaveSearchFilter('Fit', 'fit', ['Fit', 'Größe']));
        self::assertSame(['de_DE' => 'Größe'], $kept->translations, 'a save without them keeps them');
        $this->shop->languageOfRequest->locale = 'de_DE';
        self::assertSame([$filter->id => 'Größe'], $this->shop->contentTranslations->translated('search_filter', [$filter->id], 'label'));

        $this->filters->delete($filter->id);
        self::assertSame([], $this->shop->translationRecords->all('search_filter', [$filter->id]));
    }

    public function testACategoryOffersAtMostAHundredFilters(): void
    {
        $this->expectException(SearchRuleViolation::class);
        new CategoryFilters(10, range(1, 101));
    }

    /** @return list<string> */
    private function keys(?int $categoryId, int ...$above): array
    {
        return array_map(static fn(SearchFilterView $filter): string => $filter->key, $this->search->filters($categoryId, array_values($above)));
    }
}
