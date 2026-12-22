<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Privacy;

/** A record as the lines of a person's export: each value by its name, a list or a map as JSON. */
final class PersonalRows
{
    /**
     * @param array<array-key, mixed> $record values by name; a script's map may have numbers for names
     *
     * @return list<array{name: string, value: string}>
     */
    public static function of(array $record): array
    {
        $rows = [];
        foreach ($record as $name => $value) {
            $rows[] = ['name' => (string) $name, 'value' => \is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value, \JSON_UNESCAPED_UNICODE)];
        }

        return $rows;
    }
}
