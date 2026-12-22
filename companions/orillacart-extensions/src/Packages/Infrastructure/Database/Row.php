<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

/** A row of the extensions' tables, each column read as what it holds. */
final readonly class Row
{
    /** @param array<string, mixed> $columns */
    public function __construct(private array $columns) {}

    public function int(string $column): int
    {
        $value = $this->columns[$column] ?? null;

        return is_numeric($value) ? (int) $value : 0;
    }

    public function text(string $column): string
    {
        return $this->textOrNull($column) ?? '';
    }

    public function textOrNull(string $column): ?string
    {
        $value = $this->columns[$column] ?? null;

        return \is_string($value) ? $value : null;
    }

    public function moment(string $column): \DateTimeImmutable
    {
        return new \DateTimeImmutable($this->text($column), new \DateTimeZone('UTC'));
    }

    /** @return array<mixed>|null */
    public function json(string $column): ?array
    {
        $value = json_decode($this->text($column), true);

        return \is_array($value) ? $value : null;
    }

    /** @return array<string, mixed> */
    public function map(string $column): array
    {
        $map = [];
        foreach ($this->json($column) ?? [] as $name => $value) {
            $map[(string) $name] = $value;
        }

        return $map;
    }

    /** @return array<string, string> */
    public function texts(string $column): array
    {
        return array_filter($this->map($column), \is_string(...));
    }

    public static function written(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }
}
