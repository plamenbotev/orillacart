<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\CarrierRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of carriers does, MySQL's and the tests' alike (PLAN 1160): the carriers by their place, then
 * by name as the database's collation orders it; a change kept; nothing for a carrier that is not there.
 */
abstract class CarrierRepositoryContract extends TestCase
{
    /** Names no shop gives, so a test on a site with carriers of its own sees only its own. */
    protected const string PREFIX = 'Contract carrier ';

    abstract protected function carriers(): CarrierRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testCarriersAreListedByPlaceThenByName(): void
    {
        $carriers = $this->carriers();
        foreach ([['second', 2], ['Zebra', 1], ['alpha', 1]] as [$name, $position]) {
            $this->inTransaction(static fn() => $carriers->save(new Carrier(self::PREFIX . $name, true, $position)));
        }
        $this->forget();

        self::assertSame([self::PREFIX . 'alpha', self::PREFIX . 'Zebra', self::PREFIX . 'second'], $this->own($carriers->all()), 'by place, then by name as the collation orders it, not capitals first');
    }

    public function testACarrierIsFoundWithItsChangesUntilItIsRemoved(): void
    {
        $carriers = $this->carriers();
        $carrier = new Carrier(self::PREFIX . 'Courier', true, 3);
        $this->inTransaction(static fn() => $carriers->save($carrier));
        $id = $carrier->id();
        self::assertSame([self::PREFIX . 'Courier'], $this->own($carriers->all()), 'listed once saved: no list kept from before');
        $this->forget();

        $found = self::kept($carriers->find($id));
        self::assertSame([self::PREFIX . 'Courier', true, 3], [$found->name(), $found->isActive(), $found->position()]);
        $found->rename(self::PREFIX . 'Post');
        $found->activate(false);
        $this->inTransaction(static fn() => $carriers->save($found));
        $this->forget();
        $found = self::kept($carriers->find($id));
        self::assertSame([self::PREFIX . 'Post', false], [$found->name(), $found->isActive()]);

        $this->inTransaction(static fn() => $carriers->remove($found));
        $this->forget();
        self::assertNull($carriers->find($id));
        self::assertSame([], $this->own($carriers->all()));
    }

    /**
     * @param list<Carrier> $carriers
     *
     * @return list<string> the names of the test's own, in the order given
     */
    private function own(array $carriers): array
    {
        return array_values(array_filter(array_map(static fn(Carrier $carrier): string => $carrier->name(), $carriers), static fn(string $name): bool => str_starts_with($name, self::PREFIX)));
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
