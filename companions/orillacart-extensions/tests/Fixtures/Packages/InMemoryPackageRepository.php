<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Packages;

use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageChangedMeanwhile;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Infrastructure\Database\HeldPackages;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** Held to PackageRepositoryContract with the database's. */
final class InMemoryPackageRepository implements PackageRepository
{
    use WrittenInTransactions;

    private readonly HeldPackages $held;

    public function __construct(?ImmediateTransactions $transactions = null, private readonly PackageRows $kept = new PackageRows())
    {
        $this->held = new HeldPackages();
        $this->transactions = $transactions;
    }

    public function all(): array
    {
        $rows = $this->kept->rows;
        uasort($rows, static fn(array $a, array $b): int => strcasecmp($a['values']['name'], $b['values']['name']));

        return array_values(array_filter(array_map(fn(string $slug): ?Package => $this->find($slug), array_keys($rows))));
    }

    public function find(string $slug): ?Package
    {
        $row = $this->kept->rows[$slug] ?? null;

        return $row === null ? null : $this->held->of($slug, $row['id'], $row['revision'], $row['values'], static fn(): array => array_values($row['files']));
    }

    public function save(Package $package): void
    {
        $this->written('An extension');
        if ($package->isSaved()) {
            return;
        }
        $row = $this->kept->rows[$package->slug()] ?? null;
        if ($package->revision() === 0) {
            if ($row !== null) {
                throw new \RuntimeException(\sprintf('Duplicate entry \'%s\' for key \'package_slug\'', $package->slug()));
            }
            $row = ['id' => ++$this->kept->last, 'files' => []];
        } elseif ($row === null || $row['id'] !== $package->id() || $row['revision'] !== $package->revision()) {
            throw new PackageChangedMeanwhile();
        }
        $changes = $package->fileChanges();
        $files = array_column($changes['written'], null, 'path') + array_diff_key($row['files'], array_flip($changes['removed']));
        $this->kept->rows[$package->slug()] = ['id' => $row['id'], 'revision' => $package->revision() + 1, 'values' => $package->values(), 'files' => $files];
        $package->saved($row['id'], $package->revision() + 1);
        $this->held->saved($package);
    }

    public function remove(Package $package): void
    {
        $this->written('An extension');
        unset($this->kept->rows[$package->slug()]);
        $this->held->removed($package);
    }
}
