<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Search\Application\SearchFilterPackages;
use OrillaCart\Search\Domain\SearchFilter;
use OrillaCart\Search\Infrastructure\Doctrine\DoctrineSearchFilterRepository;
use OrillaCart\Tests\Fixtures\Translations\TranslationPackageSourceContract;
use OrillaCart\Translations\Application\TranslationPackageSource;

/** The shop's filters as packages of words, from MySQL, to the same contract as the tests' source (FewObjectsTest). */
final class SearchFilterPackagesTest extends TranslationPackageSourceContract
{
    use ContractInMySql;

    private const string KEY = 'c1160-package';

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function source(): TranslationPackageSource
    {
        return new SearchFilterPackages(new DoctrineSearchFilterRepository($this->entities()));
    }

    protected function anObject(): int
    {
        $filters = new DoctrineSearchFilterRepository($this->entities());
        $filter = new SearchFilter('Colour', self::KEY, ['Colour']);
        $this->inTransaction(static fn() => $filters->save($filter));
        $this->forget();

        return $filter->id();
    }

    protected function gone(): int
    {
        return 2_000_000_160;
    }

    private function clean(): void
    {
        $this->deleteOwn('search_filters', 'filter_key = %s', self::KEY);
    }
}
