<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Shell;

use Symfony\Component\DependencyInjection\Container;

/**
 * `$app` at the shell's prompt (design 80): any service of the plugin, by its id or by its class's short name, as
 * `$app->get('OrderRepository')`. The shell's container keeps every working service reachable
 * (Kernel::shellContainer()); Tab after `$app->get('` offers the names.
 */
final readonly class ShellServices
{
    /** @var array<string, list<string>> the ids by their short name, lower case */
    private array $byName;

    public function __construct(private Container $container)
    {
        $byName = [];
        foreach ($this->ids() as $id) {
            $byName[strtolower(self::shortName($id))][] = $id;
        }
        $this->byName = $byName;
    }

    /**
     * The service of this id, or of this short name when one service has it.
     *
     *     $app->get('OrderRepository')
     *     $app->get(\OrillaCart\Ordering\Application\OrderService::class)
     */
    public function get(string $name): object
    {
        $name = ltrim($name, '\\');
        if ($this->container->has($name)) {
            $service = $this->container->get($name);
            if (\is_object($service)) {
                return $service;
            }
        }
        $ids = $this->byName[strtolower($name)] ?? [];
        if (\count($ids) === 1) {
            return $this->get($ids[0]);
        }
        throw new \InvalidArgumentException($ids === []
            ? \sprintf('No service is named "%s". Type $app->get(\' and press Tab to see their names.', $name)
            : \sprintf('Several services are named "%s"; give one of their ids: %s', $name, implode(', ', $ids)));
    }

    /**
     * The ids of the services, the plugin's and its libraries'.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_values(array_filter($this->container->getServiceIds(), static fn(string $id): bool => str_contains($id, '\\')));
    }

    /**
     * What Tab offers for the name typed: short names when it has no backslash, ids when it has, the ones that
     * begin with it first.
     *
     * @return list<string>
     */
    public function names(string $typed): array
    {
        $typed = strtolower(ltrim($typed, '\\'));
        $names = str_contains($typed, '\\')
            ? $this->ids()
            : array_values(array_unique(array_map(static fn(string $id): string => self::shortName($id), array_merge(...array_values($this->byName)))));
        $found = array_values(array_filter($names, static fn(string $name): bool => str_contains(strtolower($name), $typed)));
        usort($found, static fn(string $a, string $b): int => [!str_starts_with(strtolower($a), $typed), $a] <=> [!str_starts_with(strtolower($b), $typed), $b]);

        return $found;
    }

    /** The container itself, for what the shortcuts do not cover. */
    public function container(): Container
    {
        return $this->container;
    }

    public function __toString(): string
    {
        return \sprintf('%d services: $app->get(\'OrderRepository\'), Tab after $app->get(\' lists them', \count($this->ids()));
    }

    private static function shortName(string $id): string
    {
        $at = strrpos($id, '\\');

        return $at === false ? $id : substr($id, $at + 1);
    }
}
