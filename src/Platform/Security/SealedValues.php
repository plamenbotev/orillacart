<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Security;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Platform\Doctrine\SealedJsonType;
use OrillaCart\Platform\Doctrine\SealedStringType;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\HoldsSealedValues;
use OrillaCart\Shared\Security\Secrets;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Every value the shop keeps sealed: the sealed columns (found through Doctrine's mapping: a webhook's secret, a
 * payment method's and a carrier's credentials), what else holds some (an option), and what add-ons keep
 * (HoldsSecrets). Those sealed with an earlier
 * key, or never sealed, are sealed again with the current key, for `wp orillacart doctor --fix`; one that no key
 * opens is left as it is, for the owner to enter again.
 */
final readonly class SealedValues
{
    /**
     * @param iterable<HoldsSealedValues> $holders
     */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Secrets $secrets,
        #[AutowireIterator(HoldsSealedValues::SEALED_VALUES_TAG)]
        private iterable $holders,
        private Transactions $transactions,
        private WordPressExtensions $addOns,
        private LoggerInterface $logger,
    ) {}

    /**
     * @return array{stale: int, unreadable: int} how many are not sealed with the current key but open, and how many no key opens
     */
    public function count(): array
    {
        return $this->walk(false);
    }

    /**
     * @return array{resealed: int, unreadable: int}
     */
    public function reseal(): array
    {
        $counts = $this->walk(true);

        return ['resealed' => $counts['stale'], 'unreadable' => $counts['unreadable']];
    }

    /**
     * @return array{stale: int, unreadable: int}
     */
    private function walk(bool $write): array
    {
        $stale = 0;
        $unreadable = 0;
        foreach ($this->entityManager->getMetadataFactory()->getAllMetadata() as $metadata) {
            [$columnsStale, $columnsUnreadable] = $this->walkColumns($metadata, $write);
            $stale += $columnsStale;
            $unreadable += $columnsUnreadable;
        }
        foreach ($this->holders as $holder) {
            $values = $holder->sealedValues();
            $opens = array_filter($values, fn(string $value): bool => $this->secrets->open($value) !== null);
            $unreadable += \count($values) - \count($opens);
            $toReseal = \count(array_filter($opens, fn(string $value): bool => !$this->secrets->sealedWithCurrentKey($value)));
            $stale += $toReseal;
            if ($write && $toReseal > 0 && \count($opens) === \count($values)) {
                $holder->resealValues();
            }
        }

        foreach ($this->addOns->secretHolders() as $holder) {
            [$addOnStale, $addOnUnreadable] = $this->walkAddOn($holder, $write);
            $stale += $addOnStale;
            $unreadable += $addOnUnreadable;
        }

        return ['stale' => $stale, 'unreadable' => $unreadable];
    }

    /**
     * What one add-on keeps sealed itself. One that fails is logged, and the shop's own values and the other add-ons'
     * are gone through all the same.
     *
     * @return array{int, int} stale, unreadable
     */
    private function walkAddOn(HoldsSecrets $holder, bool $write): array
    {
        $again = [];
        $unreadable = 0;
        try {
            foreach ($holder->sealed() as $key => $sealed) {
                if ($sealed === '' || $this->secrets->sealedWithCurrentKey($sealed)) {
                    continue;
                }
                $plain = $this->secrets->open($sealed);
                $plain === null ? ++$unreadable : $again[$key] = $this->secrets->seal($plain);
            }
            if ($write && $again !== []) {
                $this->transactions->run(static fn() => $holder->replace($again));
            }
        } catch (\Throwable $e) {
            $this->logger->error('The secrets of the add-on "{addOn}" could not be gone through, and stay as they are: {message}', ['addOn' => $holder->id(), 'message' => $e->getMessage(), 'exception' => $e]);

            return [0, $unreadable];
        }

        return [\count($again), $unreadable];
    }

    /**
     * @param ClassMetadata<object> $metadata
     *
     * @return array{int, int} stale, unreadable
     */
    private function walkColumns(ClassMetadata $metadata, bool $write): array
    {
        $columns = [];
        foreach ($metadata->fieldMappings as $mapping) {
            if (\in_array($mapping->type, [SealedStringType::NAME, SealedJsonType::NAME], true)) {
                $columns[$mapping->columnName] = $mapping->type;
            }
        }
        $connection = $this->entityManager->getConnection();
        $table = $metadata->getTableName();
        if ($columns === [] || $metadata->isMappedSuperclass || !$connection->createSchemaManager()->tablesExist([$table])) {
            return [0, 0];
        }
        // A table's values sealed again together, in the shop's transaction (PLAN 1159).
        return $this->transactions->run(fn(): array => $this->walkTable($metadata, $columns, $write));
    }

    /**
     * @param ClassMetadata<object> $metadata
     * @param array<string, string> $columns  the sealed columns and their types
     *
     * @return array{int, int} stale, unreadable
     */
    private function walkTable(ClassMetadata $metadata, array $columns, bool $write): array
    {
        $connection = $this->entityManager->getConnection();
        $table = $metadata->getTableName();
        $identifier = $metadata->getIdentifierColumnNames();
        $version = $metadata->isVersioned && $metadata->versionField !== null ? $metadata->getColumnName($metadata->versionField) : null;
        $quoted = array_map($connection->quoteIdentifier(...), [...$identifier, ...array_keys($columns)]);
        $stale = 0;
        $unreadable = 0;
        foreach ($connection->fetchAllAssociative(\sprintf('SELECT %s FROM %s', implode(', ', $quoted), $connection->quoteIdentifier($table))) as $row) {
            foreach ($columns as $column => $type) {
                $kept = $row[$column];
                if (!\is_string($kept)) {
                    continue;
                }
                $sealed = $type === SealedJsonType::NAME ? self::unwrap($kept) : $kept;
                if ($sealed === '' || $this->secrets->sealedWithCurrentKey($sealed)) {
                    continue;
                }
                $plain = $this->secrets->open($sealed);
                if ($plain === null) {
                    ++$unreadable;
                    continue;
                }
                ++$stale;
                if ($write) {
                    $again = $this->secrets->seal($plain);
                    $value = $type === SealedJsonType::NAME ? json_encode(['sealed' => $again], \JSON_THROW_ON_ERROR) : $again;
                    $where = array_intersect_key($row, array_flip($identifier));
                    if ($version === null) {
                        $connection->update($table, [$column => $value], $where);
                    } else {
                        // A versioned row's version moves too (design 79): a save of a copy read before is refused.
                        $connection->executeStatement(\sprintf(
                            'UPDATE %1$s SET %2$s = ?, %3$s = %3$s + 1 WHERE %4$s',
                            $connection->quoteIdentifier($table),
                            $connection->quoteIdentifier($column),
                            $connection->quoteIdentifier($version),
                            implode(' AND ', array_map(static fn(string $key): string => $connection->quoteIdentifier($key) . ' = ?', array_keys($where))),
                        ), [$value, ...array_values($where)]);
                    }
                }
            }
        }

        return [$stale, $unreadable];
    }

    /** The sealed text inside a sealed JSON column's {"sealed": "…"}; JSON kept plain is itself what to seal. */
    private static function unwrap(string $kept): string
    {
        $decoded = json_decode($kept, true);
        if (\is_array($decoded) && array_keys($decoded) === ['sealed'] && \is_string($decoded['sealed'])) {
            return $decoded['sealed'];
        }

        return $kept;
    }
}
