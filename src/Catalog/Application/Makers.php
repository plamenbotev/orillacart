<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\MakerView;
use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Domain\MakerDraft;
use OrillaCart\Catalog\Domain\MakerNotFound;
use OrillaCart\Catalog\Domain\MakerRepository;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The companies the product pages name as makers, and as responsible persons in the EU (design 96). The one owner of
 * who may be a responsible person.
 */
final readonly class Makers
{
    public function __construct(
        private MakerRepository $makers,
        private ProductRepository $products,
        private GeographyService $geography,
        private Transactions $transactions,
    ) {}

    /** @return list<MakerView> by name */
    public function makers(): array
    {
        return array_map($this->view(...), $this->makers->all());
    }

    /** @return array<int, string> by id */
    public function names(): array
    {
        $names = [];
        foreach ($this->makers->all() as $maker) {
            $names[$maker->id()] = $maker->name();
        }

        return $names;
    }

    /**
     * @throws CatalogRuleViolation
     */
    public function create(SaveMaker $command): MakerView
    {
        $maker = $this->transactions->run(function () use ($command): Maker {
            $maker = new Maker($this->draft($command, null));
            $this->makers->save($maker);

            return $maker;
        });

        return $this->view($maker);
    }

    /**
     * @throws MakerNotFound
     * @throws CatalogRuleViolation
     */
    public function update(int $id, SaveMaker $command): MakerView
    {
        $maker = $this->transactions->run(function () use ($id, $command): Maker {
            $maker = $this->get($id);
            $maker->change($this->draft($command, $id));
            $this->makers->save($maker);

            return $maker;
        });

        return $this->view($maker);
    }

    /**
     * @throws MakerNotFound
     * @throws CatalogRuleViolation while a product or another maker names it
     */
    public function delete(int $id): void
    {
        $this->transactions->run(function () use ($id): void {
            $maker = $this->get($id);
            $products = $this->products->countNamingMaker($id);
            if ($products > 0) {
                throw new CatalogRuleViolation('%1$s is named by %2$d products: choose another maker for them first.', 'orillacart_maker_in_use', values: [$maker->name(), $products]);
            }
            $other = array_find($this->makers->all(), static fn(Maker $one): bool => $one->responsibleId() === $id);
            if ($other !== null) {
                throw new CatalogRuleViolation('%1$s is the responsible person of %2$s: choose another for it first.', 'orillacart_maker_in_use', values: [$maker->name(), $other->name()]);
            }
            $this->makers->delete($maker);
        });
    }

    /**
     * Who answers in the EU for the maker's products: the one the product names, or the maker's own; nobody who is
     * not in the EU themselves.
     */
    public function responsible(?Maker $maker, ?int $productsOwn = null): ?Maker
    {
        $id = $productsOwn ?? $maker?->responsibleId();
        $named = $id === null ? null : array_find($this->makers->all(), static fn(Maker $one): bool => $one->id() === $id);

        return $named !== null && $this->inEu($named) ? $named : null;
    }

    public function inEu(Maker $maker): bool
    {
        return $this->geography->locate($maker->country(), null)?->inEu === true;
    }

    /**
     * Checks the ids a product names.
     *
     * @throws CatalogRuleViolation for one that does not exist, or a responsible person outside the EU
     */
    public function check(?int $makerId, ?int $responsibleId): void
    {
        foreach (array_filter([$makerId, $responsibleId], static fn(?int $id): bool => $id !== null) as $id) {
            if ($this->makers->find($id) === null) {
                throw new CatalogRuleViolation('There is no maker %d.', 'orillacart_unknown_maker', values: [$id]);
            }
        }
        $responsible = $responsibleId === null ? null : $this->makers->find($responsibleId);
        if ($responsible !== null && !$this->inEu($responsible)) {
            throw new CatalogRuleViolation('%s is not in the EU, so it cannot be a responsible person there.', 'orillacart_responsible_outside_eu', values: [$responsible->name()]);
        }
    }

    private function view(Maker $maker): MakerView
    {
        $inEu = $this->inEu($maker);

        return MakerView::of($maker, $inEu, !$inEu && $this->responsible($maker) === null);
    }

    private function get(int $id): Maker
    {
        return $this->makers->find($id) ?? throw new MakerNotFound($id);
    }

    /**
     * @throws CatalogRuleViolation for a brand, a category or the rest that another maker makes already
     */
    private function draft(SaveMaker $command, ?int $id): MakerDraft
    {
        $this->check(null, $command->responsibleId);
        foreach ($this->makers->all() as $other) {
            if ($other->id() === $id) {
                continue;
            }
            if (array_intersect($command->brandIds, $other->brandIds()) !== []) {
                throw new CatalogRuleViolation('One of the brands is made by %s already.', 'orillacart_brand_has_a_maker', values: [$other->name()]);
            }
            if (array_intersect($command->categoryIds, $other->categoryIds()) !== []) {
                throw new CatalogRuleViolation('One of the categories is made by %s already.', 'orillacart_category_has_a_maker', values: [$other->name()]);
            }
            if ($command->makesTheRest && $other->makesTheRest()) {
                throw new CatalogRuleViolation('%s makes the products no other maker is named for already.', 'orillacart_rest_has_a_maker', values: [$other->name()]);
            }
        }

        return new MakerDraft($command->name, $command->address, strtoupper($command->country), $command->contact, $command->responsibleId, $command->brandIds, $command->categoryIds, $command->makesTheRest);
    }
}
