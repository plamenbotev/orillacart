<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\TranslationPackageSource;
use PHPUnit\Framework\TestCase;

/**
 * What every source of packages of words does, the areas' and the tests' alike (PLAN 1160): a kind a package's name
 * can be read back from (WPML knows a package as "kind-id"), a title for translators; an object's package of its
 * own kind and id, with its words each once; none for an object that is gone; every object among its ids.
 */
abstract class TranslationPackageSourceContract extends TestCase
{
    abstract protected function source(): TranslationPackageSource;

    /** @return int an object of the source's kind, made with words to translate */
    abstract protected function anObject(): int;

    /** @return int an id no object of the kind has */
    abstract protected function gone(): int;

    public function testItsKindNamesAPackageAndItsTitleIsForTranslators(): void
    {
        $source = $this->source();

        self::assertMatchesRegularExpression('/^[a-z0-9_]+$/', $source->kind(), 'as WpmlStringPackages::ofPackage() reads a package\'s name back');
        self::assertNotSame('', trim($source->title()));
    }

    public function testAnObjectsPackageHasItsWordsEachOnceAndAGoneOneHasNone(): void
    {
        $id = $this->anObject();
        $source = $this->source();

        $package = $source->package($id);
        self::assertNotNull($package);
        self::assertSame([$source->kind(), $id], [$package->kind, $package->id]);
        self::assertNotSame('', trim($package->title));
        self::assertNotSame([], $package->strings, 'words to translate');
        $keys = array_map(static fn(PackageString $string): string => $string->key(), $package->strings);
        self::assertSame($keys, array_values(array_unique($keys)), 'each word once');
        self::assertContains($id, [...$source->ids()], 'among its ids, to register them all');

        self::assertNull($source->package($this->gone()), 'an object that is gone has no package');
    }
}
