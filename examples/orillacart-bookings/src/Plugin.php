<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Staff\StaffRight;

/** What the plugin tells the shop of itself. Everything else is made by its own container, when it is first needed. */
final class Plugin
{
    /** The plugin's name for its data, for good. */
    public const string NAME = 'acmebookings';
    public const string RIGHT = 'acme_bookings_manage';
    public const string BOOKED = 'acme_bookings_booked';
    public const string CANCELLED = 'acme_bookings_cancelled';

    public static function register(Registry $registry, string $file): void
    {
        // First, and not caught: until its tables are there, the shop leaves the whole plugin out and says why.
        $database = $registry->tables(new Tables(self::NAME, $file, [
            1 => 'CREATE TABLE {slots} (
                starts_at DATETIME NOT NULL PRIMARY KEY,
                order_id INT NOT NULL,
                INDEX order_id (order_id)
            )',
        ]));
        $store = $registry->store(new StoreDeclaration(self::NAME, $file, __('Bookings', 'acme-bookings'), objects: [
            new ObjectType('appointment', [
                new Field('order', Kind::Order),
                new Field('startsAt', Kind::Date, indexed: true),
                new Field('note', Kind::Text),
            ], Appointment::class),
        ]));

        $services = Services::of($registry, $store, $database);

        $registry->staffRight(new StaffRight(self::RIGHT, __('Bookings', 'acme-bookings'), __('Sees, makes and cancels appointments.', 'acme-bookings')));
        $values = ['appointment' => 'int', 'order' => 'int'];
        $registry->event(new EventDeclaration(self::BOOKED, __('An appointment was booked.', 'acme-bookings'), $values, webhook: true, order: 'order'));
        $registry->event(new EventDeclaration(self::CANCELLED, __('An appointment was cancelled.', 'acme-bookings'), $values, webhook: true, order: 'order'));

        // Their attributes say what they answer; the shop asks the container for one only when something calls it.
        $registry->add(Routes::class, static fn(): Routes => $services->get(Routes::class));
        $registry->add(Upkeep::class, static fn(): Upkeep => $services->get(Upkeep::class));
        $registry->personalData($services->get(HeldSlots::class));

        $registry->adminScreen(new AdminScreen(
            id: 'acme_bookings',
            title: __('Appointments', 'acme-bookings'),
            access: self::RIGHT,
            script: plugins_url('admin/appointments.js', $file),
            dependencies: ['wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n'],
            version: '1.0.0',
        ));
    }
}
