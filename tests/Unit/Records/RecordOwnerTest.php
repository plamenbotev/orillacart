<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Records\Domain\RecordOwner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Both a script extension and a PHP plugin choose their names freely (PLAN 1308): the same name is two owners. */
final class RecordOwnerTest extends TestCase
{
    public function testAScriptAndAPluginOfOneNameAreTwoOwners(): void
    {
        self::assertNotSame(RecordOwner::script('bookings')->key(), RecordOwner::plugin('bookings')->key());
        self::assertNotSame(RecordOwner::script('plugin')->key(), RecordOwner::plugin('script')->key());
    }

    public function testAnOwnerIsReadBackFromItsKey(): void
    {
        foreach ([RecordOwner::script('tickets'), RecordOwner::plugin('bookings')] as $owner) {
            self::assertEquals($owner, RecordOwner::of($owner->key()));
        }
    }

    /** @return iterable<string, array{string}> */
    public static function noKeys(): iterable
    {
        yield 'no kind' => ['bookings'];
        yield 'another kind' => ['theme:bookings'];
        yield 'nothing' => [''];
    }

    #[DataProvider('noKeys')]
    public function testAKeyOfNoKnownKindIsNobodys(string $key): void
    {
        $this->expectException(\UnexpectedValueException::class);
        RecordOwner::of($key);
    }

    public function testANameLongerThanItsColumnIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecordOwner::script(str_repeat('a', 42));
    }
}
