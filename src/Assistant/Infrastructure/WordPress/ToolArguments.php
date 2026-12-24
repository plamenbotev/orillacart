<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

/** What a call of a tool gave, read as the kind it should be; anything else is refused with what to give. */
final class ToolArguments
{
    /**
     * @param array<string, mixed> $arguments
     */
    public static function id(array $arguments): int
    {
        $id = $arguments['id'] ?? null;
        if (!\is_int($id) || $id < 1) {
            throw new \InvalidArgumentException('Give id, a number from 1.');
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public static function requiredString(array $arguments, string $key, int $most): string
    {
        $value = $arguments[$key] ?? null;
        if (!\is_string($value) || trim($value) === '' || mb_strlen($value) > $most) {
            throw new \InvalidArgumentException("Give {$key}, 1 to {$most} characters.");
        }

        return trim($value);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public static function optionalString(array $arguments, string $key): ?string
    {
        $value = $arguments[$key] ?? null;
        if ($value !== null && !\is_string($value)) {
            throw new \InvalidArgumentException("{$key} is text.");
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    public static function optionalInt(array $arguments, string $key): ?int
    {
        $value = $arguments[$key] ?? null;
        if ($value !== null && !\is_int($value)) {
            throw new \InvalidArgumentException("{$key} is a whole number.");
        }

        return $value;
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return list<string>|null
     */
    public static function strings(array $arguments, string $key): ?array
    {
        if (!\array_key_exists($key, $arguments)) {
            return null;
        }
        $values = $arguments[$key];
        $names = [];
        foreach (\is_array($values) ? $values : [null] as $value) {
            if (!\is_string($value) || trim($value) === '') {
                throw new \InvalidArgumentException("{$key} is a list of names.");
            }
            $names[] = trim($value);
        }

        return $names;
    }
}
