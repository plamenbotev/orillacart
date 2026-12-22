<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Records;

use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StoreDeclaration;

/** What the tests' add-on for bookings keeps. */
final class BookingsStore
{
    public const string NAME = 'bookings1308';

    public static function declaration(string $file = 'bookings/bookings.php', string $name = self::NAME): StoreDeclaration
    {
        return new StoreDeclaration($name, $file, 'Bookings', [
            new RecordField(ShopRecord::Order, 'gate', Kind::Text, 'Gate', edited: true),
            new RecordField(ShopRecord::Order, 'bookedAt', Kind::Date, 'Booked for', edited: true, themes: true),
            new RecordField(ShopRecord::Order, 'reminded', Kind::Bool, 'Reminded', shown: true),
            new RecordField(ShopRecord::Order, 'reference', Kind::Text, 'Reference'),
            new RecordField(ShopRecord::Product, 'gifts', Kind::Number, 'Gifts left'),
            new RecordField(ShopRecord::Product, 'room', Kind::Choice, 'Room', of: ['Blue', 'Red'], edited: true, themes: true, filter: 'Room'),
            new RecordField(ShopRecord::Customer, 'favourites', Kind::List, 'Favourites', edited: true),
        ], [
            self::appointment(),
            new ObjectType('counter', [new Field('key', Kind::Text, indexed: true), new Field('count', Kind::Number)]),
        ]);
    }

    public static function appointment(): ObjectType
    {
        return new ObjectType('appointment', [
            new Field('startsAt', Kind::Date, indexed: true),
            new Field('order', Kind::Order),
            new Field('customer', Kind::Customer),
            new Field('seats', Kind::Number, indexed: true),
            new Field('state', Kind::Choice, indexed: true, of: ['new', 'moved', 'done']),
            new Field('extras', Kind::List),
            new Field('note', Kind::Text),
        ], Appointment::class);
    }
}
