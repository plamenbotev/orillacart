<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Event\Events;
use OrillaCartExtensions\Packages\Application\AddOnEventReference;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use PHPUnit\Framework\TestCase;

/** What the assistant and the editor read of the events this shop's add-ons declare (PLAN 1300). */
final class AddOnEventReferenceTest extends TestCase
{
    public function testTheReferenceListsTheEventsAddOnsDeclare(): void
    {
        $events = self::createStub(Events::class);
        $events->method('declared')->willReturn([new EventDeclaration('bookings_made', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int'])]);

        $reference = new AddOnEventReference(new ScriptReference(new HostCatalog([])), $events)->reference();

        self::assertSame(['addon_bookings_made' => 'arguments: [appointment (int), order (int or null)], each also event.<its name>. A customer booked an appointment.'], $reference['addon_events']);
        self::assertArrayHasKey('events', $reference);
    }
}
