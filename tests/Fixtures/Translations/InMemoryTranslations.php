<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslatableTypes;
use OrillaCart\Translations\Domain\TranslationRepository;

/**
 * The translations table in memory, with the types the tests give it. Given the shop's transactions, it holds again
 * what it held when one that failed began, and refuses every write outside one, as the table's statements are
 * refused (PLAN 1195).
 */
final class InMemoryTranslations implements TranslationRepository, TranslatableTypes
{
    use WrittenInTransactions;

    /** @var array<string, array<int, array<string, array<string, string>>>> by type, id, field and locale */
    private array $rows = [];
    /** @var array<string, array<int, array<string, array<string, string>>>> the service's copies, by type, id, field and locale */
    private array $copies = [];
    /** @var array<string, TranslatableType> */
    private array $types = [];

    /** Given the shop's transactions: as strict as the table, and rolled back with them. */
    public function in(ImmediateTransactions $transactions): self
    {
        $this->transactions = $transactions;

        return $this;
    }

    public function add(TranslatableType ...$types): self
    {
        foreach ($types as $type) {
            $this->types[$type->type()] = $type;
        }

        return $this;
    }

    public function get(string $type): ?TranslatableType
    {
        return $this->types[$type] ?? null;
    }

    public function values(string $type, array $ids, string $field, string $locale): array
    {
        $values = [];
        foreach ($ids as $id) {
            $fields = $this->rows[$type][$id] ?? [];
            $locales = $fields[self::stored($fields, $field)] ?? [];
            $value = $locales[self::stored($locales, $locale)] ?? null;
            if ($value !== null) {
                $values[$id] = $value;
            }
        }

        return $values;
    }

    public function inLocale(string $type, array $ids, string $locale): array
    {
        $values = [];
        foreach ($ids as $id) {
            foreach ($this->rows[$type][$id] ?? [] as $field => $locales) {
                if (isset($locales[self::stored($locales, $locale)])) {
                    $values[$id][$field] = $locales[self::stored($locales, $locale)];
                }
            }
        }

        return $values;
    }

    public function all(string $type, array $ids): array
    {
        // In the table's order: by field, then locale.
        $all = array_intersect_key($this->rows[$type] ?? [], array_flip($ids));
        foreach ($all as &$fields) {
            ksort($fields);
            foreach ($fields as &$locales) {
                ksort($locales);
            }
        }
        unset($fields, $locales);
        ksort($all);

        return $all;
    }

    public function replace(string $type, int $id, array $fields): void
    {
        if ($fields !== []) {
            $this->written('A translation');
        }
        foreach ($fields as $field => $locales) {
            // The field's rows go, whatever the letter case they were written in, as `field IN (?)` finds them.
            $this->rows[$type][$id] = self::without($this->rows[$type][$id] ?? [], $field);
            $this->rows[$type][$id][$field] = array_filter($locales, static fn(string $value): bool => $value !== '');
            if ($this->rows[$type][$id][$field] === []) {
                unset($this->rows[$type][$id][$field]);
            }
        }
        if (($this->rows[$type][$id] ?? []) === []) {
            unset($this->rows[$type][$id]);
        }
    }

    public function forget(string $type, array $ids): void
    {
        $this->written('A translation');
        foreach ($ids as $id) {
            unset($this->rows[$type][$id], $this->copies[$type][$id]);
        }
    }

    public function serviceCopies(string $type, array $ids): array
    {
        return array_intersect_key($this->copies[$type] ?? [], array_flip($ids));
    }

    public function keepServiceCopies(string $type, int $id, array $fields): void
    {
        $this->written('A translation service\'s copy');
        foreach ($fields as $field => $locales) {
            foreach ($locales as $locale => $value) {
                // The copy of the field in the locale, whatever the letter case it was kept in, gives way.
                $stored = self::stored($this->copies[$type][$id] ?? [], $field);
                $copies = self::without($this->copies[$type][$id][$stored] ?? [], $locale);
                $this->copies[$type][$id] = self::without($this->copies[$type][$id] ?? [], $field);
                $this->copies[$type][$id][$stored] = [...$copies, $locale => $value];
            }
        }
    }

    /**
     * The key the map holds for a name, as the table's _ci columns compare names: "Name" is "name", "de_de" is
     * "de_DE" (PLAN 1197); the name itself when none is held.
     *
     * @param array<array-key, mixed> $map
     */
    private static function stored(array $map, string $name): string
    {
        foreach (array_keys($map) as $key) {
            if (MappedKeys::same((string) $key, $name)) {
                return (string) $key;
            }
        }

        return $name;
    }

    /**
     * The map without the name, whatever its letter case.
     *
     * @template T
     *
     * @param array<string, T> $map
     *
     * @return array<string, T>
     */
    private static function without(array $map, string $name): array
    {
        return array_filter($map, static fn(string|int $key): bool => !MappedKeys::same((string) $key, $name), ARRAY_FILTER_USE_KEY);
    }
}
