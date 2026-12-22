<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Packages\Application\AddOnEventReference;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\ScriptReference;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use PHPUnit\Framework\TestCase;

/** What the assistant and the editor read of the events this shop's add-ons declare (PLAN 1300). */
final class AddOnEventReferenceTest extends TestCase
{
    public function testTheReferenceListsTheEventsAddOnsDeclare(): void
    {
        $extensions = new FixedExtensions([]);
        $extensions->addOnEvents = [new EventDeclaration('bookings_made', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int'])];

        $reference = new AddOnEventReference(new ScriptReference(new HostCatalog([])), $extensions)->reference();

        self::assertSame(['addon_bookings_made' => 'arguments: [appointment (int), order (int or null)], each also event.<its name>. A customer booked an appointment.'], $reference['addon_events']);
        self::assertArrayHasKey('events', $reference);
    }
}
