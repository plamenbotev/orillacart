<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of shipping classes does, MySQL's and the tests' alike (PLAN 1160): the classes by name as the
 * database's collation orders them, a name taken whatever its letter case, and nothing for a class that is not there.
 */
abstract class ShippingClassRepositoryContract extends TestCase
{
    /** Names no shop gives, so a test on a site with classes of its own sees only its own. */
    protected const string PREFIX = 'Contract class ';

    abstract protected function classes(): ShippingClassRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testClassesAreListedByNameWhateverItsLetterCase(): void
    {
        $classes = $this->classes();
        foreach (['bulky', 'Fragile', 'apple'] as $name) {
            $this->inTransaction(static fn() => $classes->save(new ShippingClass(self::PREFIX . $name)));
        }
        $this->forget();

        self::assertSame([self::PREFIX . 'apple', self::PREFIX . 'bulky', self::PREFIX . 'Fragile'], $this->own($classes->all()), 'by name as the collation orders it, not capitals first');
    }

    public function testANameIsTakenWhateverItsLetterCaseExceptByItself(): void
    {
        $classes = $this->classes();
        $bulky = new ShippingClass(self::PREFIX . 'Bulky');
        $this->inTransaction(static fn() => $classes->save($bulky));
        $id = $bulky->id();
        $this->forget();

        self::assertTrue($classes->isNameTaken(self::PREFIX . 'Bulky'));
        self::assertTrue($classes->isNameTaken(mb_strtoupper(self::PREFIX . 'bulky')), 'as the collation compares names');
        self::assertTrue($classes->isNameTaken('  ' . self::PREFIX . 'Bulky '), 'trimmed');
        self::assertFalse($classes->isNameTaken(self::PREFIX . 'Bulky', $id), 'not by the class itself');
        self::assertFalse($classes->isNameTaken(self::PREFIX . 'Heavy'));
    }

    public function testAClassIsFoundUntilItIsRemoved(): void
    {
        $classes = $this->classes();
        $class = new ShippingClass(self::PREFIX . 'Heavy');
        $this->inTransaction(static fn() => $classes->save($class));
        $id = $class->id();
        $this->forget();

        $found = $classes->find($id);
        self::assertNotNull($found);
        self::assertSame(self::PREFIX . 'Heavy', $found->name());

        $found->rename(self::PREFIX . 'Heavier');
        $this->inTransaction(static fn() => $classes->save($found));
        $this->forget();
        self::assertSame(self::PREFIX . 'Heavier', $classes->find($id)?->name(), 'a change is kept');

        $this->inTransaction(static fn() => $classes->remove(self::kept($classes->find($id))));
        $this->forget();
        self::assertNull($classes->find($id));
        self::assertFalse($classes->isNameTaken(self::PREFIX . 'Heavier'));
        self::assertSame([], $this->own($classes->all()));
    }

    /**
     * @param list<ShippingClass> $classes
     *
     * @return list<string> the names of the test's own, in the order given
     */
    private function own(array $classes): array
    {
        return array_values(array_filter(array_map(static fn(ShippingClass $class): string => $class->name(), $classes), static fn(string $name): bool => str_starts_with($name, self::PREFIX)));
    }

    /**
     * What a find gave, which the test saved: there.
     *
     * @template T of object
     *
     * @param T|null $found
     *
     * @return T
     */
    private static function kept(?object $found): object
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
