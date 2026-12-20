<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Translations;

use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslatableTypes;
use OrillaCart\Translations\Domain\TranslationRepository;

/**
 * The translations table in memory, with the types the tests give it. Given the shop's transactions, it holds again
 * what it held when one that failed began; a replace and a service copy run in their own when none is open, as
 * MySQL's do, a forget only in the caller's.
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
            $value = $this->rows[$type][$id][$field][$locale] ?? null;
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
                if (isset($locales[$locale])) {
                    $values[$id][$field] = $locales[$locale];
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
        foreach ($fields as $field => $locales) {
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
        foreach ($fields as $field => $locales) {
            foreach ($locales as $locale => $value) {
                $this->copies[$type][$id][$field][$locale] = $value;
            }
        }
    }
}
