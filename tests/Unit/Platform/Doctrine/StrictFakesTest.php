<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Inventory\Domain\StockItem;
use OrillaCart\Inventory\Domain\StockItemKind;
use OrillaCart\Inventory\Domain\StockLevel;
use OrillaCart\Inventory\Domain\Stockroom;
use OrillaCart\Inventory\Domain\StockroomDetails;
use OrillaCart\Tests\Fixtures\MappedKeys;
use PHPUnit\Framework\TestCase;

/**
 * The tests' in-memory stores refuse what the database refuses (design 79, PLAN 1067): a store of an entity with
 * a unique key checks it on every save, from the entity's own mapping.
 */
final class StrictFakesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../../..';

    public function testEveryStoreOfAnEntityWithAUniqueKeyRefusesADuplicate(): void
    {
        $unchecked = [];
        foreach (self::files(self::ROOT . '/tests/Fixtures/*/InMemory*.php') as $file) {
            $source = (string) file_get_contents($file);
            foreach ($this->entitiesWithKeys() as $short => $class) {
                $saves = preg_match('/public function (save|add)\w*\(' . $short . ' \$/', $source) === 1;
                if ($saves && !str_contains($source, 'MappedKeys::refuseDuplicate(')) {
                    $unchecked[] = basename($file) . ' saves ' . $class;
                }
            }
        }

        self::assertSame([], $unchecked, 'call MappedKeys::refuseDuplicate() where the store saves');
    }

    public function testASecondRowWithOneKeyIsRefusedAndTheSameRowSavedAgainIsNot(): void
    {
        $room = new Stockroom(new StockroomDetails('Sofia', 1, 2));
        $level = new StockLevel($room, new StockItem(StockItemKind::Product, 5), 1);
        MappedKeys::refuseDuplicate($level, [$level]);
        MappedKeys::refuseDuplicate(new StockLevel($room, new StockItem(StockItemKind::Product, 6), 1), [$level]);

        $this->expectException(UniqueConstraintViolationException::class);
        MappedKeys::refuseDuplicate(new StockLevel($room, new StockItem(StockItemKind::Product, 5), 3), [$level]);
    }

    /**
     * @return array<string, class-string> by short name
     */
    private function entitiesWithKeys(): array
    {
        $entities = [];
        foreach (self::files(self::ROOT . '/src/*/Domain/*.php') as $file) {
            $source = (string) file_get_contents($file);
            if (!str_contains($source, '#[ORM\Entity') || preg_match('/^namespace (\S+);/m', $source, $namespace) !== 1) {
                continue;
            }
            $class = $namespace[1] . '\\' . basename($file, '.php');
            if (class_exists($class) && MappedKeys::of($class) !== []) {
                $entities[basename($file, '.php')] = $class;
            }
        }
        self::assertNotEmpty($entities);

        return $entities;
    }

    /**
     * @return list<string>
     */
    private static function files(string $pattern, int $flags = 0): array
    {
        $files = glob($pattern, $flags);

        return $files === false ? [] : $files;
    }
}
