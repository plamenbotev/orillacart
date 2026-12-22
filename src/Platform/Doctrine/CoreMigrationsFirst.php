<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\Migrations\Version\Comparator;
use Doctrine\Migrations\Version\Version;

/**
 * The order migrations run in (design 81): the core's first, then each companion's in the order the companions
 * are listed, each plugin's by date. A companion builds on the core's tables, never the other way round; Doctrine's
 * own order, by class name, would put a companion's namespace before the core's.
 */
final readonly class CoreMigrationsFirst implements Comparator
{
    /** @param list<string> $namespaces the core's migrations' namespace, then each companion's */
    public function __construct(private array $namespaces) {}

    public function compare(Version $a, Version $b): int
    {
        return [$this->rank((string) $a), (string) $a] <=> [$this->rank((string) $b), (string) $b];
    }

    private function rank(string $version): int
    {
        foreach ($this->namespaces as $rank => $namespace) {
            if (str_starts_with($version, $namespace . '\\')) {
                return $rank;
            }
        }

        return \count($this->namespaces);
    }
}
