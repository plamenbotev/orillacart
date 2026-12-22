<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Records\Domain\RecordOwner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Whose an add-on's records are (PLAN 1308, 1314). */
final class RecordOwnerTest extends TestCase
{
    public function testAPluginAndAnothersPartOfOneNameAreTwoOwners(): void
    {
        $owners = [RecordOwner::plugin('bookings'), RecordOwner::plugin('extensions', 'bookings'), RecordOwner::plugin('forms', 'bookings'), RecordOwner::plugin('bookings', 'extensions')];

        self::assertCount(4, array_unique(array_map(static fn(RecordOwner $owner): string => $owner->key(), $owners)));
        self::assertSame(['bookings', 'bookings', 'bookings', 'extensions'], array_column($owners, 'name'), 'what the shop calls each outside');
    }

    public function testAnOwnerIsReadBackFromItsKey(): void
    {
        $longest = RecordOwner::plugin(str_repeat('a', 40), str_repeat('b', 40));
        self::assertSame(RecordOwner::LONGEST, \strlen($longest->key()));
        foreach ([RecordOwner::plugin('bookings'), RecordOwner::plugin('extensions', 'lead_times'), $longest] as $owner) {
            self::assertEquals($owner, RecordOwner::of($owner->key()));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function noKeys(): iterable
    {
        yield 'no kind' => ['bookings'];
        yield 'another kind' => ['theme:bookings'];
        yield 'nothing' => [''];
        yield 'a part of a part' => ['plugin:a:b:c'];
    }

    #[DataProvider('noKeys')]
    public function testAKeyOfNoKnownKindIsNobodys(string $key): void
    {
        $this->expectException(\UnexpectedValueException::class);
        RecordOwner::of($key);
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function noNames(): iterable
    {
        yield 'too long' => [str_repeat('a', 41), null];
        yield 'a part too long' => ['a', str_repeat('a', 41)];
        yield 'one that reads as another\'s part' => ['extensions:bookings', null];
        yield 'a part that reads as another' => ['a', 'b:c'];
        yield 'a line after it' => ["a\n", null];
        yield 'a part of no name' => ['a', ''];
    }

    #[DataProvider('noNames')]
    public function testANameThatIsNoneIsRefused(string $plugin, ?string $part): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecordOwner::plugin($plugin, $part);
    }
}
