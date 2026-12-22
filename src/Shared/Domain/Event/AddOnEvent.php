<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain\Event;

/**
 * An add-on's own event happened (Extension\Event\EventDeclaration). Announced as the action orillacart_addon_ and its
 * name, so no name an add-on takes is ever one of the shop's.
 */
final readonly class AddOnEvent implements PublicEvent
{
    public const string PREFIX = 'addon_';

    /** @param list<scalar|array<array-key, mixed>|null> $values */
    public function __construct(private string $name, private array $values) {}

    public function hookName(): string
    {
        return self::PREFIX . $this->name;
    }

    public function hookArguments(): array
    {
        return $this->values;
    }
}
