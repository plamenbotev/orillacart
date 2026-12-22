<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/**
 * The values the shop saved for a gateway's or shipping method's settings.
 */
final readonly class Settings
{
    /**
     * @param array<string, string|bool> $values by key
     */
    public function __construct(private array $values = []) {}

    /** A text, secret, number or choice; empty when not set. */
    public function text(string $key): string
    {
        $value = $this->values[$key] ?? '';

        return \is_string($value) ? $value : '';
    }

    public function flag(string $key): bool
    {
        return ($this->values[$key] ?? false) === true;
    }

    /**
     * The first required setting of these without a value: what a gateway or courier says it is not ready for
     * (since version 42).
     *
     * @param list<Setting> $fields
     */
    public function missing(array $fields): ?Setting
    {
        return array_find($fields, fn(Setting $field): bool => $field->required && ($this->values[$field->key] ?? '') === '');
    }

    /** @return array<string, string|bool> */
    public function all(): array
    {
        return $this->values;
    }
}
