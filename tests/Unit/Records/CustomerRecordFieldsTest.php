<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Records\Application\DeclaresFields;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Tests\Fixtures\Records\StoreShop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An extension's fields are saved on the shop's own customers only: a member of staff, or a user who is not one of
 * the shop's, is not found and nothing is written.
 */
final class CustomerRecordFieldsTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function notCustomers(): iterable
    {
        yield 'a manager' => [true];
        yield 'no such user' => [false];
    }

    #[DataProvider('notCustomers')]
    public function testFieldsAreNotSavedOnWhoIsNotACustomer(bool $staff): void
    {
        $shop = new StoreShop();
        $id = $staff ? $shop->accounts->add('manager@example.com') : 404;
        if ($staff) {
            $shop->accounts->staff[] = $id;
        }
        $loyalty = new class implements DeclaresFields {
            public function sections(string $kind): array
            {
                return [new FieldSection(RecordOwner::script('loyalty'), 'Loyalty', [new FieldSpec('tier', 'text', 'Tier', null, false, null, [], false, false, false)])];
            }

            public function checked(FieldSection $section, FieldSpec $field, mixed $value): mixed
            {
                return $value;
            }
        };

        try {
            $shop->fields($loyalty)->save('customer', $id, 'loyalty', ['tier' => 'gold']);
            self::fail('nobody of that id is a customer');
        } catch (CustomerNotFound) {
            self::assertSame([], $shop->records->fieldsOf(RecordOwner::script('loyalty'), 'customer', $id));
        }
    }
}
