<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Packages\Application\RunningExtensions;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Packages\Domain\PackageStates;

final readonly class DoctrinePackageRepository implements PackageRepository, PackageStates
{
    public function __construct(private EntityManagerInterface $entityManager, private ?RunningExtensions $running = null) {}

    public function all(): array
    {
        /** @var list<Package> */
        return $this->entityManager->getRepository(Package::class)->findBy([], ['name' => 'ASC']);
    }

    public function enabled(): array
    {
        try {
            /** @var list<Package> $enabled */
            $enabled = $this->entityManager->getRepository(Package::class)->findBy(['state' => PackageState::Enabled], ['slug' => 'ASC']);
            if ($enabled !== []) {
                $this->running?->running();
            } elseif (!$this->entityManager->getConnection()->isTransactionActive()) {
                // Inside a transaction "none" may be this request's own unsaved word, which a rollback takes back.
                $this->running?->noneFound();
            }

            return $enabled;
        } catch (TableNotFoundException) {
            // Asked on every request, so also on one that comes before the shop's tables are there (files newer
            // than the database, until an administrator's request upgrades it): no extension runs yet.
            return [];
        }
    }

    public function find(string $slug): ?Package
    {
        return $this->entityManager->getRepository(Package::class)->findOneBy(['slug' => $slug]);
    }

    /** Read with a query of its own, not from the entity this request holds, which may be older (PLAN 978). */
    public function servedStamp(string $slug): ?string
    {
        $metadata = $this->entityManager->getClassMetadata(Package::class);
        $row = $this->entityManager->getConnection()->fetchAssociative(
            \sprintf(
                'SELECT %s AS state, %s AS granted, %s AS checksum, %s AS files FROM %s WHERE %s = ?',
                $metadata->getColumnName('state'),
                $metadata->getColumnName('granted'),
                $metadata->getColumnName('enabledChecksum'),
                $metadata->getColumnName('enabledFiles'),
                $metadata->getTableName(),
                $metadata->getColumnName('slug'),
            ),
            [$slug],
        );
        if ($row === false) {
            return null;
        }
        $granted = json_decode(\is_string($row['granted']) ? $row['granted'] : '[]', true);
        $files = \is_string($row['files']) ? json_decode($row['files'], true) : null;
        $pairs = null;
        if (\is_array($files)) {
            $pairs = [];
            foreach ($files as $file) {
                if (\is_array($file) && \is_string($file[0] ?? null) && \is_string($file[1] ?? null)) {
                    $pairs[] = [$file[0], $file[1]];
                }
            }
        }

        return Package::stamp(
            \is_string($row['state']) ? $row['state'] : '',
            \is_array($granted) ? array_values(array_filter($granted, \is_string(...))) : [],
            \is_string($row['checksum']) ? $row['checksum'] : '',
            $pairs,
        );
    }

    public function save(Package $package): void
    {
        $this->entityManager->persist($package);
        $this->entityManager->flush();
        $package->state() === PackageState::Enabled ? $this->running?->running() : $this->running?->changed();
    }

    public function remove(Package $package): void
    {
        $this->entityManager->remove($package);
        $this->entityManager->flush();
        $this->running?->changed();
    }
}
