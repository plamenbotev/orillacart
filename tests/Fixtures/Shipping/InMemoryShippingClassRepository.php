<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Domain\ShippingClass;
use OrillaCart\Shipping\Domain\ShippingClassRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * Keeps shipping classes in memory and numbers them on save, as the database does.
 */
final class InMemoryShippingClassRepository implements ShippingClassRepository
{
    use WrittenInTransactions;

    /** @var array<int, ShippingClass> */
    private array $classes = [];
    private int $nextId = 1;

    public function all(): array
    {
        $classes = array_values($this->classes);
        // By name as MySQL's collation orders it (PLAN 1160).
        usort($classes, static fn(ShippingClass $a, ShippingClass $b): int => [MappedKeys::order($a->name(), $b->name()), $a->id()] <=> [0, $b->id()]);

        return $classes;
    }

    public function find(int $id): ?ShippingClass
    {
        return $this->classes[$id] ?? null;
    }

    public function isNameTaken(string $name, ?int $exceptId = null): bool
    {
        foreach ($this->classes as $id => $class) {
            if ($id !== $exceptId && MappedKeys::same($class->name(), trim($name))) {
                return true;
            }
        }

        return false;
    }

    public function save(ShippingClass $class): void
    {
        MappedKeys::refuseTooLong($class);
        $this->written('A shipping class');
        $id = new \ReflectionProperty(ShippingClass::class, 'id');
        if ($id->getValue($class) === null) {
            $id->setValue($class, $this->nextId++);
        }
        $this->classes[$class->id()] = $class;
    }

    public function remove(ShippingClass $class): void
    {
        $this->written('A shipping class');
        unset($this->classes[$class->id()]);
    }
}
