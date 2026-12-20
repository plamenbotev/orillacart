<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Translations\Domain\TranslationRepository;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's translations does, MySQL's and the tests' alike (PLAN 1160): each object's fields
 * in each locale, read by field, by locale or all of them; a field's translations replaced whole, an empty one left
 * out; an object's translations and the service's copies of them forgotten together; nothing kept of a transaction
 * that failed.
 */
abstract class TranslationRepositoryContract extends TestCase
{
    /** Types no shop has. */
    protected const string TYPE = 'c1160_colour';
    protected const string OTHER = 'c1160_size';

    abstract protected function translations(): TranslationRepository;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testEachObjectsFieldsAreReadByFieldByLocaleOrAll(): void
    {
        $this->replaced(self::TYPE, 1, ['name' => ['de_DE' => 'Rot', 'fr_FR' => 'Rouge'], 'description' => ['de_DE' => 'Ein Rot']]);
        $this->replaced(self::TYPE, 2, ['name' => ['de_DE' => 'Blau']]);
        $this->replaced(self::OTHER, 1, ['name' => ['de_DE' => 'Groß']]);
        $translations = $this->translations();

        self::assertSame([1 => 'Rot', 2 => 'Blau'], self::sorted($translations->values(self::TYPE, [2, 1, 3], 'name', 'de_DE')), 'those translated, of the type asked for');
        self::assertSame([1 => 'Rouge'], $translations->values(self::TYPE, [1, 2], 'name', 'fr_FR'));
        self::assertSame([1 => ['description' => 'Ein Rot', 'name' => 'Rot'], 2 => ['name' => 'Blau']], self::sorted($translations->inLocale(self::TYPE, [1, 2], 'de_DE')));
        self::assertSame([
            1 => ['description' => ['de_DE' => 'Ein Rot'], 'name' => ['de_DE' => 'Rot', 'fr_FR' => 'Rouge']],
            2 => ['name' => ['de_DE' => 'Blau']],
        ], $translations->all(self::TYPE, [2, 1]), 'by object, field and locale');
        self::assertSame([], $translations->values(self::TYPE, [], 'name', 'de_DE'));
        self::assertSame([], $translations->inLocale(self::TYPE, [], 'de_DE'));
        self::assertSame([], $translations->all(self::TYPE, []));
    }

    public function testAFieldsTranslationsAreReplacedWholeAndAnEmptyOneIsLeftOut(): void
    {
        $this->replaced(self::TYPE, 1, ['name' => ['de_DE' => 'Rot', 'fr_FR' => 'Rouge', 'it_IT' => 'Rosso'], 'description' => ['de_DE' => 'Ein Rot']]);

        $this->replaced(self::TYPE, 1, ['name' => ['de_DE' => 'Dunkelrot', 'fr_FR' => '']]);

        self::assertSame([1 => ['description' => ['de_DE' => 'Ein Rot'], 'name' => ['de_DE' => 'Dunkelrot']]], $this->translations()->all(self::TYPE, [1]), 'the locales left out of the field are gone with it; the other field stays');

        $this->replaced(self::TYPE, 1, ['name' => ['de_DE' => ''], 'description' => []]);
        self::assertSame([], $this->translations()->all(self::TYPE, [1]), 'none left');
    }

    public function testTheServicesCopiesAreKeptEachInPlaceOfTheOneBefore(): void
    {
        $translations = $this->translations();
        $this->inTransaction(static fn() => $translations->keepServiceCopies(self::TYPE, 1, ['name' => ['de_DE' => 'Rot', 'fr_FR' => 'Rouge']]));
        $this->inTransaction(static fn() => $translations->keepServiceCopies(self::TYPE, 1, ['name' => ['de_DE' => 'Dunkelrot']]));
        $this->inTransaction(static fn() => $translations->keepServiceCopies(self::OTHER, 1, ['name' => ['de_DE' => 'Groß']]));

        self::assertSame([1 => ['name' => ['de_DE' => 'Dunkelrot', 'fr_FR' => 'Rouge']]], self::sorted($translations->serviceCopies(self::TYPE, [1, 2])), 'the French one kept: the service gave no new one');
        self::assertSame([], $translations->serviceCopies(self::TYPE, []));
        self::assertSame([], $translations->all(self::TYPE, [1]), 'a copy is not a translation');
    }

    public function testAnObjectsTranslationsAndTheServicesCopiesAreForgottenTogether(): void
    {
        $translations = $this->translations();
        foreach ([1, 2] as $id) {
            $this->replaced(self::TYPE, $id, ['name' => ['de_DE' => "Rot {$id}"]]);
            $this->inTransaction(static fn() => $translations->keepServiceCopies(self::TYPE, $id, ['name' => ['de_DE' => "Rot {$id}"]]));
        }
        $this->replaced(self::OTHER, 1, ['name' => ['de_DE' => 'Groß']]);

        $this->inTransaction(static fn() => $translations->forget(self::TYPE, [1]));

        self::assertSame([2 => ['name' => ['de_DE' => 'Rot 2']]], $translations->all(self::TYPE, [1, 2]));
        self::assertSame([2 => ['name' => ['de_DE' => 'Rot 2']]], $translations->serviceCopies(self::TYPE, [1, 2]));
        self::assertSame([1 => 'Groß'], $translations->values(self::OTHER, [1], 'name', 'de_DE'), 'of the type asked for only');

        $this->expectException(\LogicException::class);
        $translations->forget(self::TYPE, [2]);
    }

    /**
     * PLAN 1197: the table compares field and locale names as its _ci collation does, so "Name" in "de_de" is the
     * name in de_DE: found, and written over.
     */
    public function testFieldAndLocaleNamesMatchWhateverTheirLetterCase(): void
    {
        $translations = $this->translations();
        $this->replaced(self::TYPE, 1, ['name' => ['de_DE' => 'Rot']]);

        self::assertSame([1 => 'Rot'], $translations->values(self::TYPE, [1], 'Name', 'de_de'));
        self::assertSame([1 => ['name' => 'Rot']], $translations->inLocale(self::TYPE, [1], 'DE_de'));

        $this->replaced(self::TYPE, 1, ['NAME' => ['de_DE' => 'Blau']]);
        self::assertSame([1 => 'Blau'], $translations->values(self::TYPE, [1], 'name', 'de_DE'), 'the field written over, not kept beside');
        self::assertCount(1, $translations->all(self::TYPE, [1])[1] ?? [], 'one field');
    }

    /**
     * PLAN 1195: a translation and a service's copy are written in the caller's transaction, as every write of a
     * repository's, so an object's change and its translations are kept together or not at all; outside one they
     * are refused, here as in the database.
     */
    public function testAWriteNeedsATransaction(): void
    {
        $translations = $this->translations();
        $refused = 0;
        foreach ([
            static fn() => $translations->replace(self::TYPE, 1, ['name' => ['de_DE' => 'Blau']]),
            static fn() => $translations->keepServiceCopies(self::TYPE, 1, ['name' => ['de_DE' => 'Blau']]),
        ] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }

        self::assertSame(2, $refused, 'every write outside a transaction is refused');
        self::assertSame([], $translations->all(self::TYPE, [1]), 'nothing kept');
        self::assertSame([], $translations->serviceCopies(self::TYPE, [1]), 'no copy kept');
    }

    public function testNothingIsKeptOfATransactionThatFailed(): void
    {
        $translations = $this->translations();
        $this->replaced(self::TYPE, 1, ['name' => ['de_DE' => 'Rot']]);

        try {
            $this->inTransaction(static function () use ($translations): void {
                $translations->replace(self::TYPE, 1, ['name' => ['de_DE' => 'Blau']]);
                $translations->replace(self::TYPE, 2, ['name' => ['de_DE' => 'Grün']]);
                $translations->keepServiceCopies(self::TYPE, 2, ['name' => ['de_DE' => 'Grün']]);

                throw new \RuntimeException('The work after it failed.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([1 => ['name' => ['de_DE' => 'Rot']]], $translations->all(self::TYPE, [1, 2]), 'as before the transaction');
        self::assertSame([], $translations->serviceCopies(self::TYPE, [2]));
    }

    /** @param array<string, array<string, string>> $fields */
    private function replaced(string $type, int $id, array $fields): void
    {
        $translations = $this->translations();
        $this->inTransaction(static fn() => $translations->replace($type, $id, $fields));
    }

    /**
     * The answer in the order of its keys, at every depth: the database gives rows in no order unless asked.
     *
     * @param array<mixed> $answer
     *
     * @return array<mixed>
     */
    private static function sorted(array $answer): array
    {
        ksort($answer);
        foreach ($answer as &$value) {
            if (\is_array($value)) {
                $value = self::sorted($value);
            }
        }

        return $answer;
    }
}
