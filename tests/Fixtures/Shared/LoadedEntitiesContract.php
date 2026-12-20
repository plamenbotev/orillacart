<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the entities a request loaded does, Doctrine's and the tests' alike (PLAN 1160): after a
 * statement past the entities, what is read again of their classes is what the store holds, and a row that went is
 * not found; forgetting them all does the same for every class.
 */
abstract class LoadedEntitiesContract extends TestCase
{
    /** Names no shop gives. */
    protected const string PREFIX = 'Contract loaded ';

    abstract protected function loadedEntities(): LoadedEntities;

    /** The store the entities are read from, through what the request loaded. */
    abstract protected function classes(): ShippingClassRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** A statement that renames the class without going through its entity. */
    abstract protected function renamedPast(int $id, string $name): void;

    /** A statement that deletes the class without going through its entity. */
    abstract protected function removedPast(int $id): void;

    public function testWhatIsReadAgainIsWhatTheStoreHolds(): void
    {
        $classes = $this->classes();
        $bulky = $this->made('Bulky');
        $fragile = $this->made('Fragile');
        self::assertNotNull($classes->find($bulky), 'loaded');
        self::assertNotNull($classes->find($fragile), 'loaded');

        $this->renamedPast($bulky, self::PREFIX . 'Heavy');
        $this->removedPast($fragile);
        $this->loadedEntities()->reread(ShippingClass::class);

        self::assertSame(self::PREFIX . 'Heavy', self::nameOf($classes->find($bulky)), 'read again');
        self::assertNull($classes->find($fragile), 'a row that went is not found');
        $this->loadedEntities()->reread(ShippingClass::class);
    }

    public function testWhatIsForgottenIsReadFromTheStore(): void
    {
        $classes = $this->classes();
        $bulky = $this->made('Bulky');
        self::assertNotNull($classes->find($bulky), 'loaded');

        $this->renamedPast($bulky, self::PREFIX . 'Heavy');
        $this->loadedEntities()->forget();

        self::assertSame(self::PREFIX . 'Heavy', self::nameOf($classes->find($bulky)));
    }

    private static function nameOf(?ShippingClass $class): ?string
    {
        return $class?->name();
    }

    private function made(string $name): int
    {
        $classes = $this->classes();
        $class = new ShippingClass(self::PREFIX . $name);
        $this->inTransaction(static fn() => $classes->save($class));

        return $class->id();
    }
}
