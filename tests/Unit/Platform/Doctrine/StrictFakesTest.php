<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Customers\Domain\CustomerGroup;
use OrillaCart\Inventory\Domain\StockItem;
use OrillaCart\Inventory\Domain\StockItemKind;
use OrillaCart\Inventory\Domain\StockLevel;
use OrillaCart\Inventory\Domain\Stockroom;
use OrillaCart\Inventory\Domain\StockroomDetails;
use OrillaCart\Payment\Domain\Payment;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\ProviderId;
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
        foreach (self::stores() as $file) {
            $source = (string) file_get_contents($file);
            foreach ($this->entities(static fn(string $class): bool => self::keyed($class)) as $short => $class) {
                if (self::saves($source, $short) && !str_contains($source, 'MappedKeys::refuseDuplicate(')) {
                    $unchecked[] = basename($file) . ' saves ' . $class;
                }
            }
        }

        self::assertSame([], $unchecked, 'call MappedKeys::refuseDuplicate() where the store saves');
    }

    /** PLAN 1145: the database cuts longer text without a word (WordPress turns strict mode off); a store refuses it. */
    public function testEveryStoreOfAnEntityWithTextRefusesTextLongerThanItsColumn(): void
    {
        $unchecked = [];
        foreach (self::stores() as $file) {
            $source = (string) file_get_contents($file);
            foreach ($this->entities(static fn(string $class): bool => self::bounded($class)) as $short => $class) {
                if (self::saves($source, $short) && !str_contains($source, 'MappedKeys::refuseDuplicate(') && !str_contains($source, 'MappedKeys::refuseTooLong(')) {
                    $unchecked[] = basename($file) . ' saves ' . $class;
                }
            }
        }

        self::assertSame([], $unchecked, 'call MappedKeys::refuseDuplicate() or refuseTooLong() where the store saves');
    }

    public function testTextLongerThanItsColumnIsRefused(): void
    {
        $payment = new Payment(1, 'paypal', Money::of('10'), 'EUR', new \DateTimeImmutable());
        $payment->refer(str_repeat('x', ProviderId::LENGTH));
        MappedKeys::refuseTooLong($payment);

        new \ReflectionProperty(Payment::class, 'reference')->setValue($payment, str_repeat('x', ProviderId::LENGTH + 1));
        $this->expectException(\LengthException::class);
        MappedKeys::refuseTooLong($payment);
    }

    public function testKeysCompareAsTheDatabaseCollationDoes(): void
    {
        self::assertTrue(MappedKeys::same('lamp-1', 'LAMP-1 '), 'letter case and trailing spaces aside');
        self::assertTrue(MappedKeys::same('Café', 'CAFE'), 'accents aside');
        self::assertFalse(MappedKeys::same('Тест', 'Мама'), 'other scripts keep their letters');
        self::assertTrue(MappedKeys::same('Тест', 'тест'));
        self::assertFalse(MappedKeys::same(' lamp', 'lamp'), 'leading spaces count');

        $this->expectException(UniqueConstraintViolationException::class);
        MappedKeys::refuseDuplicate(new CustomerGroup('WHOLESÁLE'), [new CustomerGroup('Wholesale')]);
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
     * @param \Closure(class-string): bool $which
     *
     * @return array<string, class-string> by short name
     */
    private function entities(\Closure $which): array
    {
        $entities = [];
        foreach (self::files(self::ROOT . '/src/*/Domain/*.php') as $file) {
            $source = (string) file_get_contents($file);
            if (!str_contains($source, '#[ORM\Entity') || preg_match('/^namespace (\S+);/m', $source, $namespace) !== 1) {
                continue;
            }
            $class = $namespace[1] . '\\' . basename($file, '.php');
            if (class_exists($class) && $which($class)) {
                $entities[basename($file, '.php')] = $class;
            }
        }
        self::assertNotEmpty($entities);

        return $entities;
    }

    /**
     * Whether a save of $class must check keys: its own, or those of a row saved with it (a variation's SKU, a
     * download grant's token, PLAN 1147).
     *
     * @param class-string $class
     * @param list<class-string> $seen
     */
    private static function keyed(string $class, array $seen = []): bool
    {
        if (MappedKeys::of($class) !== []) {
            return true;
        }
        foreach (array_diff(MappedKeys::cascaded($class), $seen) as $child) {
            if (self::keyed($child, [...$seen, $class])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param class-string $class
     * @param list<class-string> $seen
     */
    private static function bounded(string $class, array $seen = []): bool
    {
        if (MappedKeys::hasBoundedText($class)) {
            return true;
        }
        foreach (array_diff(MappedKeys::cascaded($class), $seen) as $child) {
            if (self::bounded($child, [...$seen, $class])) {
                return true;
            }
        }

        return false;
    }

    private static function saves(string $source, string $short): bool
    {
        return preg_match('/public function (save|add|remember|record|put|keep)\w*\(' . $short . ' \$/', $source) === 1;
    }

    /**
     * The tests' stores, whatever their name says: InMemory… and Memory….
     *
     * @return list<string>
     */
    private static function stores(): array
    {
        return [...self::files(self::ROOT . '/tests/Fixtures/*/InMemory*.php'), ...self::files(self::ROOT . '/tests/Fixtures/*/Memory*.php')];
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
