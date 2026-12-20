<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\Attribute;
use OrillaCart\Catalog\Domain\AttributeDraft;
use OrillaCart\Catalog\Domain\AttributeOption;
use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\AttributeSetRepository;
use OrillaCart\Catalog\Domain\OptionDraft;
use OrillaCart\Catalog\Domain\Pricing;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductDetails;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of attribute sets does, MySQL's and the tests' alike (PLAN 1160): a set saved with its
 * attributes and options, each with its id, found again as saved; the list by name as the database's _ci collation
 * orders it, and its slices; a removed set gone with its attributes and from the products that used it; and the
 * writes in a transaction only. The real side shares its tables with the site's: the run's sets are named with its
 * own tag, and its products take ids from a block far above any post's.
 */
abstract class AttributeSetRepositoryContract extends TestCase
{
    private string $tag = '';
    private int $first = 0;

    abstract protected function sets(): AttributeSetRepository;

    /** The products of the same side, to see a removed set leave them. */
    abstract protected function products(): ProductRepository;

    /**
     * Runs the work as the shop does: in a transaction.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** As a new request would: what the side holds in memory is read again from where it keeps it. */
    abstract protected function forget(): void;

    protected function setUp(): void
    {
        $this->tag = 'ZZAS' . strtoupper(bin2hex(random_bytes(3)));
        $this->first = random_int(20_000_000, 21_000_000) * 100;
    }

    /** What the run's set names start with, for the real side to take away what it made. */
    protected function tag(): string
    {
        return $this->tag;
    }

    /** The first id of the run's block of a hundred products. */
    protected function firstId(): int
    {
        return $this->first;
    }

    public function testASetIsFoundAsItWasSaved(): void
    {
        $sets = $this->sets();
        $set = $this->saved($this->set('Clothing', ['Size' => ['S', 'M'], 'Wrap' => ['Yes']], active: false));
        $this->forget();

        $found = $sets->find($set->id());
        self::assertNotNull($found);
        self::assertSame([$this->tag . ' Clothing', false], [$found->name(), $found->isActive()]);
        self::assertSame(
            [['Size', ['S', 'M']], ['Wrap', ['Yes']]],
            array_map(static fn(Attribute $attribute): array => [$attribute->name(), array_map(static fn(AttributeOption $option): string => $option->name(), $attribute->options())], $found->ownAttributes()),
            'its attributes and options, in their order',
        );
        self::assertSame(
            array_map(static fn(Attribute $attribute): array => [$attribute->id(), $attribute->savedOptionIds()], $set->ownAttributes()),
            array_map(static fn(Attribute $attribute): array => [$attribute->id(), $attribute->savedOptionIds()], $found->ownAttributes()),
            'each with the id it was given when saved',
        );
        self::assertNull($sets->find($set->id() + 1_000_000_000), 'a set that is not there');
    }

    public function testTheListIsByNameAsTheDatabaseOrdersIt(): void
    {
        $sets = $this->sets();
        $fragile = $this->saved($this->set('Fragile', ['Wrap' => ['Yes']]));
        $apple = $this->saved($this->set('apple', ['Wrap' => ['Yes']]));
        $bulky = $this->saved($this->set('Bulky', ['Wrap' => ['Yes']]));
        $twin = $this->saved($this->set('bulky', ['Wrap' => ['No']]));
        $this->forget();

        $all = $this->own($sets->all());
        self::assertSame([$apple->id(), $bulky->id(), $twin->id(), $fragile->id()], $all, 'letter case aside; the same name by id');
        $every = array_map(static fn(AttributeSet $set): int => $set->id(), $sets->all());
        $at = (int) array_search($bulky->id(), $every, true);
        self::assertSame([$bulky->id(), $twin->id()], array_map(static fn(AttributeSet $set): int => $set->id(), $sets->slice($at, 2)), 'a slice, in the list\'s order');
        self::assertSame([['Wrap', ['No']]], array_map(static fn(Attribute $attribute): array => [$attribute->name(), array_map(static fn(AttributeOption $option): string => $option->name(), $attribute->options())], $sets->slice($at + 1, 1)[0]->ownAttributes()), 'with all its attributes');
    }

    public function testARemovedSetLeavesTheProductsThatUsedIt(): void
    {
        $sets = $this->sets();
        $products = $this->products();
        $set = $this->saved($this->set('Clothing', ['Size' => ['S', 'M']]));
        $kept = $this->saved($this->set('Kept', ['Wrap' => ['Yes']]));
        $product = new Product($this->first, new ProductDetails(ProductType::Physical, new Pricing(Money::of('10'))));
        $product->replaceAttributes([], [$set, $kept]);
        $this->inTransaction(static fn() => $products->save($product));
        $this->forget();

        $this->inTransaction(static fn() => $sets->remove($sets->find($set->id()) ?? self::fail('saved')));
        $this->forget();

        self::assertNull($sets->find($set->id()));
        self::assertSame([$kept->id()], array_map(static fn(AttributeSet $used): int => $used->id(), $products->find($this->first)?->sets() ?? []), 'the product left the removed set, and kept the other');
        self::assertSame([], $products->idsUsingSet($set->id()));
        self::assertSame([], $products->optionsWithIds($set->ownAttributes()[0]->savedOptionIds()), 'its options went with it');
    }

    /** A set is saved and removed in one of the shop's transactions only, as the real store flushes (PLAN 1149). */
    public function testAWriteNeedsATransaction(): void
    {
        $sets = $this->sets();
        $kept = $this->saved($this->set('Kept', ['Wrap' => ['Yes']]));
        $refused = 0;
        foreach ([fn() => $sets->save($this->set('Refused', ['Wrap' => ['Yes']])), static fn() => $sets->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
            $this->forget();
        }

        self::assertSame(2, $refused, 'a save and a removal outside a transaction are refused');
        self::assertSame([$kept->id()], $this->own($sets->all()), 'the refused save kept nothing, the refused removal took nothing away');
    }

    /**
     * @param array<string, list<string>> $attributes the options of each attribute, by its name
     */
    private function set(string $name, array $attributes, bool $active = true): AttributeSet
    {
        $set = new AttributeSet($this->tag . ' ' . $name, $active);
        $drafts = [];
        foreach ($attributes as $attribute => $options) {
            $drafts[] = new AttributeDraft(null, $attribute, array_map(static fn(string $option): OptionDraft => new OptionDraft(null, $option, Money::zero()), $options));
        }
        $set->replaceAttributes($drafts);

        return $set;
    }

    private function saved(AttributeSet $set): AttributeSet
    {
        $sets = $this->sets();
        $this->inTransaction(static fn() => $sets->save($set));

        return $set;
    }

    /**
     * @param list<AttributeSet> $sets
     *
     * @return list<int> the run's own, in the order given
     */
    private function own(array $sets): array
    {
        return array_values(array_map(static fn(AttributeSet $set): int => $set->id(), array_filter($sets, fn(AttributeSet $set): bool => str_starts_with($set->name(), $this->tag))));
    }
}
