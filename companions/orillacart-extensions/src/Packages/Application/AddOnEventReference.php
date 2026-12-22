<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Event\Events;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Application\ScriptReference;

/** The script language's reference with the events this shop's add-ons declare, which an extension may hear too. */
final readonly class AddOnEventReference
{
    /** Before the name of an add-on's event in `on`, so none is ever one of the shop's. */
    public const string PREFIX = ExtensionDeclarations::ADD_ON_EVENT;

    public function __construct(private ScriptReference $reference, private Events $events) {}

    /** @return array<string, mixed> */
    public function reference(): array
    {
        $events = [];
        foreach ($this->events->declared() as $event) {
            $events[self::PREFIX . $event->name] = self::said($event);
        }

        return $this->reference->reference() + ['addon_events' => $events];
    }

    public function json(): string
    {
        $text = json_encode($this->reference(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return $text === false ? '{}' : $text;
    }

    private static function said(EventDeclaration $event): string
    {
        $values = array_map(static fn(string $name, string $kind): string => $name . ' (' . ltrim($kind, '?') . (str_starts_with($kind, '?') ? ' or null' : '') . ')', array_keys($event->values), $event->values);

        return \sprintf('arguments: [%s], each also event.<its name>. %s', implode(', ', $values), $event->says);
    }
}
