<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Event\Events;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use Psr\EventDispatcher\EventDispatcherInterface;

/** The add-ons' own events: what may be declared, and announcing one as the shop announces its own (WordPressActionBridge). */
final readonly class AddOnEvents implements Events
{
    private const array KINDS = ['int', 'float', 'string', 'bool', 'array'];

    public function __construct(
        private EventDispatcherInterface $events,
        private WordPressExtensions $extensions,
    ) {}

    /** @throws \LogicException for an event said wrongly */
    public static function check(EventDeclaration $event): void
    {
        if (!WordPressExtensions::isId($event->name)) {
            throw new \LogicException(\sprintf('The event "%s" is not named in lowercase letters, digits and underscores, up to 40.', $event->name));
        }
        if (trim($event->says) === '') {
            throw new \LogicException(\sprintf('The event "%s" does not say what happened.', $event->name));
        }
        // As an add-on wrote them: PHP holds nobody to the kinds the declaration's documentation lists.
        foreach ($event->values as $name => $kind) {
            if (!WordPressExtensions::isId((string) $name) || !\in_array(self::kind($kind), self::KINDS, true)) {
                throw new \LogicException(\sprintf('The value "%s" of the event "%s" is not a name in lowercase with its kind: %s, with ? before one that may be null.', $name, $event->name, implode(', ', self::KINDS)));
            }
        }
        foreach (['order' => $event->order, 'customer' => $event->customer] as $about => $name) {
            if ($name !== null && self::kind($event->values[$name] ?? '') !== 'int') {
                throw new \LogicException(\sprintf('The event "%s" is about the %s in its value "%s", which is not declared as an int.', $event->name, $about, $name));
            }
        }
    }

    public function declared(): array
    {
        return $this->extensions->addOnEvents();
    }

    public function announce(string $event, array $values = []): void
    {
        $declared = $this->extensions->addOnEvent($event) ?? throw new \LogicException(\sprintf('No active add-on declares the event "%s": give it to Registry::event().', $event));
        $given = [];
        foreach ($declared->values as $name => $kind) {
            if (!\array_key_exists($name, $values)) {
                throw new \LogicException(\sprintf('The event "%s" was announced without its value "%s".', $event, $name));
            }
            $given[] = self::value($values[$name], $kind) ?? ($values[$name] === null && $kind !== self::kind($kind)
                ? null
                : throw new \LogicException(\sprintf('The value "%s" of the event "%s" is a %s, not the %s it was declared as.', $name, $event, get_debug_type($values[$name]), $kind)));
        }
        $other = array_key_first(array_diff_key($values, $declared->values));
        if ($other !== null) {
            throw new \LogicException(\sprintf('The event "%s" was announced with "%s", which it does not declare.', $event, $other));
        }
        $this->events->dispatch(new AddOnEvent($event, $given));
    }

    /**
     * The value as its kind has it; null for one that is not of it.
     *
     * @return scalar|array<array-key, mixed>|null
     */
    private static function value(mixed $value, string $kind): int|float|string|bool|array|null
    {
        return match (self::kind($kind)) {
            'int' => \is_int($value) ? $value : null,
            'float' => \is_int($value) || \is_float($value) && is_finite($value) ? (float) $value : null,
            'string' => \is_string($value) ? $value : null,
            'bool' => \is_bool($value) ? $value : null,
            default => \is_array($value) && AddOnJobs::plain($value) ? $value : null,
        };
    }

    /** The kind without its "?". */
    private static function kind(string $kind): string
    {
        return str_starts_with($kind, '?') ? substr($kind, 1) : $kind;
    }
}
