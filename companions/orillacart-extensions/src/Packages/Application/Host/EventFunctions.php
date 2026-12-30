<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Host;

use OrillaCart\Extension\Event\Events;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedEvent;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * `events.announce(name, values)` tells the add-ons and the other extensions that one of the extension's own events
 * happened. Whoever hears it works in the background, so it costs what a job costs: the run's budget and an hour's
 * allowance (`extension_events`) hold it, also where an extension hears its own event and announces it again.
 */
final readonly class EventFunctions implements HostNamespace
{
    public function __construct(private Events $events, private PackageService $packages, private FilesUnderTest $tested, private HourlyQuota $quota) {}

    public function functions(): array
    {
        return [
            new HostFunction('events.announce', function (Context $c, mixed $name, mixed $values = null): null {
                $event = $this->declared($c, $name);
                $given = $event->given(Ops::argument($values));
                $this->quota->take($c, HourlyQuota::EVENTS, 'events');
                try {
                    $this->events->announce($event->name, $given);
                } catch (\LogicException $e) {
                    // Switched on in this very request: the shop knows its events from the next.
                    throw new ScriptError('The shop does not know the event yet: ' . $e->getMessage());
                }

                return null;
            }, 1, 2, 'events.announce(name, { value: … }?): tells the shop\'s add-ons and extensions that the event the extension declares by this name happened, with the values it declares; one left out is null. Heard once what the run saved is kept, in the background; 10 000 an hour', counts: HostFunction::JOB, inTests: function (Context $c, mixed $name, mixed $values = null): null {
                $this->declared($c, $name)->given(Ops::argument($values));

                return null;
            }, writes: true),
        ];
    }

    private function declared(Context $c, mixed $name): ScriptedEvent
    {
        $extension = $c->grant->extension;
        $name = Ops::text($name);
        $manifest = $this->tested->manifest($extension) ?? $this->packages->runningManifest($extension);
        $declaration = array_find($manifest?->ofKind('event') ?? [], static fn(array $declaration): bool => $declaration['name'] === $name);
        if ($declaration === null) {
            $name = mb_strimwidth($name, 0, 40, '…');
            throw new ScriptError(\sprintf('The extension declares no event "%s": add event "%s" { says: "What happened", values: { … } }', $name, $name));
        }

        return new ScriptedEvent($extension, $declaration);
    }
}
