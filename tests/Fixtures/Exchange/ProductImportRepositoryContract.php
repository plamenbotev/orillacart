<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Exchange;

use OrillaCart\Exchange\Domain\ImportStatus;
use OrillaCart\Exchange\Domain\ProductImport;
use OrillaCart\Exchange\Domain\ProductImportRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of product imports does, MySQL's and the tests' alike (PLAN 1160): an import is found by its id,
 * the newest is the latest, how far it got is written to its record by id (never a second record, nothing for one
 * that is gone), and a removed import is not found again.
 */
abstract class ProductImportRepositoryContract extends TestCase
{
    /** The file keys of the test's own imports. */
    protected const string KEY = 'contract-1160-';

    abstract protected function imports(): ProductImportRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAnImportIsFoundWholeAndTheNewestIsTheLatest(): void
    {
        $imports = $this->imports();
        $first = $this->saved('first', str_repeat('é', 251) . '.csv');
        $second = $this->saved('second', 'products.csv');
        $this->forget();

        $found = $this->found($first);
        self::assertSame(
            [self::KEY . 'first', str_repeat('é', 251) . '.csv', ['sku', 'name', 'price'], 3, 120, 7, '2030-01-01 10:00:00', ImportStatus::Ready, 2],
            [$found->fileKey(), $found->filename(), $found->columns(), $found->rows(), $found->position(), $found->userId(), $found->createdAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $found->status(), $found->line()],
            'whole, its name at its longest',
        );
        self::assertSame($second, $imports->latest()?->id(), 'the newest');
        self::assertNull($imports->find($second + 1000));
    }

    public function testHowFarItGotIsWrittenToItsRecord(): void
    {
        $imports = $this->imports();
        $id = $this->saved('progress', 'products.csv');
        $this->forget();
        $import = $this->found($id);
        $import->start();
        $this->inTransaction(static fn() => $imports->save($import));
        $this->forget();

        $counted = clone $this->found($id);
        $counted->reached(200, 3);
        $counted->createdRow();
        $counted->reached(260, 5);
        $counted->failedRow(4, 'Price: «abc» is no amount.');
        $this->inTransaction(static fn() => $imports->progress($counted));
        $counted->reached(300, 6);
        $counted->updatedRow();
        $counted->finish(new \DateTimeImmutable('2030-01-01 12:30:00', new \DateTimeZone('Europe/Sofia')));
        $this->inTransaction(static fn() => $imports->progress($counted));
        $this->forget();

        $found = $this->found($id);
        self::assertSame(
            [ImportStatus::Done, 300, 6, 3, 1, 1, 1, ['Row 4: Price: «abc» is no amount.'], '2030-01-01 10:30:00'],
            [$found->status(), $found->position(), $found->line(), $found->done(), $found->created(), $found->updated(), $found->failed(), $found->errors(), $found->finishedAt()?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')],
        );
        self::assertSame([$id], $this->own($id), 'one record, never a second');
    }

    public function testProgressRolledBackIsNotKept(): void
    {
        $imports = $this->imports();
        $id = $this->saved('rolled', 'products.csv');
        $this->forget();
        $counted = clone $this->found($id);
        $counted->reached(200, 3);
        $counted->createdRow();

        try {
            $this->inTransaction(static function () use ($imports, $counted): never {
                $imports->progress($counted);

                throw new \RuntimeException('The row failed.');
            });
        } catch (\RuntimeException) {
        }
        $this->forget();

        $found = $this->found($id);
        self::assertSame([120, 0], [$found->position(), $found->done()]);
    }

    public function testARemovedImportIsGoneAndItsProgressMakesNoRecord(): void
    {
        $imports = $this->imports();
        $id = $this->saved('removed', 'products.csv');
        $this->forget();
        $running = clone $this->found($id);
        $gone = $this->found($id);
        $this->inTransaction(static fn() => $imports->remove($gone));
        $this->forget();
        self::assertNull($imports->find($id));

        // A batch that ends after the import was discarded: it writes nothing, and brings nothing back.
        $running->reached(200, 3);
        $this->inTransaction(static fn() => $imports->progress($running));
        $this->forget();
        self::assertNull($imports->find($id));
    }

    /** The import as the store has it now: there. */
    private function found(int $id): ProductImport
    {
        return $this->imports()->find($id) ?? self::fail('saved, and found');
    }

    /** @return int the saved import's id */
    private function saved(string $key, string $filename): int
    {
        $imports = $this->imports();
        $import = new ProductImport(self::KEY . $key, $filename, ['sku', 'name', 'price'], 3, 120, 7, new \DateTimeImmutable('2030-01-01 10:00:00', new \DateTimeZone('UTC')));
        $this->inTransaction(static fn() => $imports->save($import));

        return $import->id();
    }

    /**
     * @return list<int> the ids of the test's imports from this one on, as the store has them
     */
    private function own(int $from): array
    {
        $imports = $this->imports();
        $ids = [];
        for ($id = $from; $id <= ($imports->latest()?->id() ?? 0); ++$id) {
            $found = $imports->find($id);
            if ($found !== null && str_starts_with($found->fileKey(), self::KEY)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
