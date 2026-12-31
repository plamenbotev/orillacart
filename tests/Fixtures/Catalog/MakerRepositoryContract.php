<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Domain\MakerDraft;
use OrillaCart\Catalog\Domain\MakerRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of makers does, MySQL's and the tests' alike (PLAN 1531): they are listed by name as the
 * database's _ci collation sorts, read again after a save or a delete; a maker is kept whole; one that another names
 * is not deleted; and all of it in a transaction only. Their names start with "Contract 1531 ".
 */
abstract class MakerRepositoryContract extends TestCase
{
    abstract protected function makers(): MakerRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAMakerIsKeptWholeAndListedByName(): void
    {
        self::assertNull($this->makers()->find(2_000_000_000));
        $zebra = $this->saved(self::draft('Contract 1531 Zebra'));
        $apple = $this->saved(new MakerDraft('Contract 1531 apple', "1 Road\r\nShenzhen", 'CN', 'https://example.com/contact', $zebra->id(), [3, 3, 4], [7], true));
        $this->forget();

        $found = $this->makers()->find($apple->id()) ?? self::fail('saved, and found');
        self::assertSame(['Contract 1531 apple', "1 Road\nShenzhen", 'CN', 'https://example.com/contact', $zebra->id(), [3, 4], [7], true], [$found->name(), $found->address(), $found->country(), $found->contact(), $found->responsibleId(), $found->brandIds(), $found->categoryIds(), $found->makesTheRest()]);
        self::assertSame([$apple->id(), $zebra->id()], $this->ours());
    }

    public function testTheListIsReadAgainAfterAChange(): void
    {
        $makers = $this->makers();
        $one = $this->saved(self::draft('Contract 1531 one'));
        self::assertSame([$one->id()], $this->ours());
        $two = $this->saved(self::draft('Contract 1531 two'));
        $id = $one->id();
        self::assertSame([$id, $two->id()], $this->ours());
        $this->inTransaction(static fn() => $makers->delete($one));
        self::assertSame([$two->id()], $this->ours());
        self::assertNull($makers->find($id));
    }

    public function testAWriteNeedsATransaction(): void
    {
        $kept = $this->saved(self::draft('Contract 1531 kept'));
        $refused = 0;
        foreach ([fn() => $this->makers()->save(new Maker(self::draft('Contract 1531 outside'))), fn() => $this->makers()->delete($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        self::assertSame(2, $refused);
    }

    public function testOneThatAnotherNamesIsNotDeleted(): void
    {
        $responsible = $this->saved(self::draft('Contract 1531 responsible'));
        $this->saved(new MakerDraft('Contract 1531 abroad', '1 Road', 'CN', 'a@example.com', $responsible->id()));

        $this->expectException(\Exception::class);
        $this->inTransaction(fn() => $this->makers()->delete($responsible));
    }

    private static function draft(string $name): MakerDraft
    {
        return new MakerDraft($name, '1 Strasse, Berlin', 'DE', 'a@example.com');
    }

    private function saved(MakerDraft $draft): Maker
    {
        $maker = new Maker($draft);
        $this->inTransaction(fn() => $this->makers()->save($maker));

        return $maker;
    }

    /** @return list<int> the ids of this contract's makers, as listed */
    private function ours(): array
    {
        return array_values(array_map(static fn(Maker $maker): int => $maker->id(), array_filter($this->makers()->all(), static fn(Maker $maker): bool => str_starts_with($maker->name(), 'Contract 1531 '))));
    }
}
