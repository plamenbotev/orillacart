<?php

declare(strict_types=1);

namespace OrillaCart\Exchange\Application;

use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Catalog\Application\ShippingClasses;
use OrillaCart\Catalog\Application\TaxGroups;

/** The tax groups, shipping classes and makers as the products file writes them: by name, as another shop's ids are others. */
final readonly class NamedGroups
{
    public function __construct(private TaxGroups $taxGroups, private ShippingClasses $shippingClasses, private Makers $makers) {}

    /** @return \Closure(?int): string a tax group's name; empty for the shop's default */
    public function taxGroupNames(): \Closure
    {
        return self::written($this->taxGroups->names());
    }

    /** @return \Closure(?int): string a shipping class's name; empty for none */
    public function shippingClassNames(): \Closure
    {
        return self::written($this->shippingClasses->names());
    }

    /** @return \Closure(?int): string a maker's name; empty for none */
    public function makerNames(): \Closure
    {
        return self::written($this->makers->names());
    }

    /** @throws \InvalidArgumentException when the shop has none of the name, or several */
    public function maker(string $name, string $column): ?int
    {
        return self::read($name, $this->makers->names(), $column);
    }

    /** @throws \InvalidArgumentException when the shop has none of the name, or several */
    public function taxGroup(string $name): ?int
    {
        return self::read($name, $this->taxGroups->names(), 'tax_group');
    }

    /** @throws \InvalidArgumentException when the shop has none of the name */
    public function shippingClass(string $name): ?int
    {
        return self::read($name, $this->shippingClasses->names(), 'shipping_class');
    }

    /**
     * @param array<int, string> $names
     *
     * @return \Closure(?int): string
     */
    private static function written(array $names): \Closure
    {
        return static fn(?int $id): string => $id === null ? '' : $names[$id] ?? '';
    }

    /** @param array<int, string> $names */
    private static function read(string $name, array $names, string $column): ?int
    {
        if ($name === '') {
            return null;
        }
        $found = array_keys($names, $name, true);

        return match (\count($found)) {
            1 => $found[0],
            0 => throw new \InvalidArgumentException(\sprintf('%s: the shop has none called "%s". Make it first, or correct the name.', $column, $name)),
            default => throw new \InvalidArgumentException(\sprintf('%s: the shop has %d called "%s". Give each its own name first.', $column, \count($found), $name)),
        };
    }
}
