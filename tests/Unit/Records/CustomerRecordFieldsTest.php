<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Records;

use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StoreDeclaration;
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
        $shop->open(new StoreDeclaration('loyalty', 'loyalty/loyalty.php', 'Loyalty', [new RecordField(ShopRecord::Customer, 'tier', Kind::Text, 'Tier', edited: true)]));

        try {
            $shop->fields()->save('customer', $id, 'loyalty', ['tier' => 'gold']);
            self::fail('nobody of that id is a customer');
        } catch (CustomerNotFound) {
            self::assertSame([], $shop->records->fieldsOf(RecordOwner::plugin('loyalty'), 'customer', $id));
        }
    }
}
