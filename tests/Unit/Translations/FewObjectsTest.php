<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Translations;

use OrillaCart\Tests\Fixtures\Translations\FewObjects;
use OrillaCart\Tests\Fixtures\Translations\TranslationPackageSourceContract;
use OrillaCart\Translations\Application\TranslationPackageSource;

/** The tests' source of packages, to the same contract as the areas' (SearchFilterPackagesTest). */
final class FewObjectsTest extends TranslationPackageSourceContract
{
    protected function source(): TranslationPackageSource
    {
        return new FewObjects('carrier', [3, 5]);
    }

    protected function anObject(): int
    {
        return 5;
    }

    protected function gone(): int
    {
        return 4;
    }
}
