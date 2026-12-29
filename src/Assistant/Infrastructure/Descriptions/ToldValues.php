<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;

/**
 * A call's values as the owner reads them: an id with the name of what it is of, a list, a thing with its parts.
 */
final readonly class ToldValues
{
    /** What SecretKeys::blanked() puts in a secret's place. */
    public const string HIDDEN = '••••';

    /** Where the shop's reads name what an argument holds the id of. */
    private const array NAMED_AT = [
        'customer_id' => '/customers', 'tax_group_id' => '/tax/groups', 'default_group_id' => '/tax/groups',
        'method_tax_group_id' => '/tax/groups', 'group_ids' => '/customer-groups', 'group_id' => '/customer-groups',
        'shipping_class_id' => '/shipping-classes', 'shipping_classes' => '/shipping-classes',
        'stockroom_id' => '/stockrooms', 'set_ids' => '/attribute-sets',
    ];

    /** How many of a value's ids are named: each is a read. */
    private const int NAMED_MOST = 20;

    /** How much of a text that goes is told; what comes is told whole. */
    private const int OLD_MOST = 300;

    public function __construct(
        private ShopReads $reads,
        private ProductContent $products,
    ) {}

    /** The value that comes, whole. */
    public function told(string $field, mixed $value): string
    {
        return $this->value($field, $value);
    }

    /** The value that goes, its start when it is long. */
    public function was(string $field, mixed $value): string
    {
        $told = $this->value($field, $value);

        return mb_strlen($told) > self::OLD_MOST ? mb_substr($told, 0, self::OLD_MOST) . '…' : $told;
    }

    /** A product by its name, or by its id where it has none. */
    public function product(int $id): string
    {
        $name = Words::plain($this->products->name($id));

        return $name === '' ? "product {$id}" : $name;
    }

    /** "shipping_option" as "shipping option". */
    public static function label(string $field): string
    {
        return str_replace('_', ' ', Words::plain($field));
    }

    /** Whether nothing is set: none, an empty text, an empty list. */
    public static function isNone(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /** A value given: whole, but for a secret. */
    public function new(string $field, mixed $value): string
    {
        return $value === self::HIDDEN ? 'a new value, not shown' : $this->told($field, $value);
    }

    /** Whether two values are one to the shop: "10" and "10.00", none and an empty text; a hidden one never is. */
    public static function same(mixed $a, mixed $b): bool
    {
        if ($a === self::HIDDEN) {
            return false;
        }
        if (self::isNone($a) || self::isNone($b)) {
            return self::isNone($a) && self::isNone($b);
        }
        if (\is_array($a) && \is_array($b)) {
            if (array_is_list($a) !== array_is_list($b) || (array_is_list($a) && \count($a) !== \count($b))) {
                return false;
            }

            return array_all(array_keys($a + $b), static fn(int|string $key): bool => self::same($a[$key] ?? null, $b[$key] ?? null));
        }
        if (\is_array($a) || \is_array($b) || \is_bool($a) || \is_bool($b)) {
            return $a === $b;
        }

        return \is_scalar($a) && \is_scalar($b) && self::decimal((string) $a) === self::decimal((string) $b);
    }

    private static function decimal(string $value): string
    {
        return preg_match('/^-?\d+\.\d+$/D', $value) === 1 ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private function value(string $field, mixed $value): string
    {
        if (self::isNone($value)) {
            return 'none';
        }
        if (\is_bool($value)) {
            return $value ? 'yes' : 'no';
        }
        if (\is_array($value) && array_is_list($value)) {
            $names = $this->names($field, $value);

            return implode(', ', array_map(fn(mixed $item, int $at): string => $names[$at] ?? $this->value($field, $item), $value, array_keys($value)));
        }
        if (\is_array($value)) {
            $parts = [];
            if (\is_int($value['product_id'] ?? null)) {
                foreach (['option_ids', 'bundle_choices', 'variation_ids'] as $choices) {
                    if (\is_array($value[$choices] ?? null)) {
                        $value[$choices] = $this->choices($value['product_id'], $value[$choices]);
                    }
                }
            }
            if (($value['kind'] ?? null) === 'product' && \is_int($value['id'] ?? null)) {
                $value = ['kind' => 'product', 'product_id' => $value['id']] + array_diff_key($value, ['id' => true]);
            }
            foreach ($value as $key => $part) {
                if (!self::isNone($part)) {
                    $parts[] = self::label((string) $key) . ': ' . $this->value((string) $key, $part);
                }
            }

            return $parts === [] ? 'none' : '(' . implode('; ', $parts) . ')';
        }
        if (!\is_scalar($value)) {
            return 'a value that cannot be shown';
        }
        $text = Words::plain((string) $value);

        return $this->names($field, [$value])[0] ?? (preg_match('/^[\p{L}\p{N}_.:@+%*#\/-]+$/uD', $text) === 1 ? $text : '"' . $text . '"');
    }

    /**
     * The names of what the ids are of, where the shop can say: '"Lamp" (12)'.
     *
     * @param list<mixed> $ids
     *
     * @return array<int, string> by their place in the list
     */
    private function names(string $field, array $ids): array
    {
        $names = [];
        foreach (\array_slice($ids, 0, self::NAMED_MOST) as $at => $id) {
            if (!\is_int($id)) {
                continue;
            }
            $name = match (1) {
                preg_match('/(?:^|_)product_ids?$/D', $field) => '"' . Words::plain($this->products->name($id)) . '"',
                preg_match('/(?:^|_)(?:category|brand)_ids?$/D', $field) => self::term($id),
                default => $this->named($field, $id),
            };
            if ($name !== null && $name !== '""') {
                $names[$at] = "{$name} ({$id})";
            }
        }

        return $names;
    }

    /** A category or brand: no route lists them. */
    private static function term(int $id): ?string
    {
        $term = get_term($id);

        return $term instanceof \WP_Term ? '"' . Words::plain(WordPressProductPosts::name($term)) . '"' : null;
    }

    private function named(string $field, int $id): ?string
    {
        $list = self::NAMED_AT[$field] ?? null;
        if ($list === null) {
            return null;
        }
        $one = $this->reads->one("{$list}/{id}", $id);
        if ($one !== null) {
            return Records::named($one);
        }
        $rows = $this->reads->one($list, null) ?? [];
        $row = array_find($rows, static fn(mixed $row): bool => \is_array($row) && ($row['id'] ?? null) === $id);

        return \is_array($row) ? Records::named($row) : null;
    }

    /**
     * A product's options and variations chosen by id, by their names: "Colour: Blue (5)", "Large, blue (31)". One
     * chosen of a bundle's items is a variation or a product of its own.
     *
     * @param array<mixed> $ids
     *
     * @return list<string>
     */
    public function choices(int $productId, array $ids): array
    {
        $ids = array_values(array_filter($ids, \is_int(...)));
        $product = $ids === [] ? null : $this->reads->one('/products/{id}', $productId);
        $names = [];
        foreach (['attributes', 'offered'] as $list) {
            foreach (\is_array($product[$list] ?? null) ? $product[$list] : [] as $attribute) {
                if (!\is_array($attribute)) {
                    continue;
                }
                foreach (\is_array($attribute['options'] ?? null) ? $attribute['options'] : [] as $option) {
                    if (\is_array($option) && \is_int($option['id'] ?? null)) {
                        $names[$option['id']] = Words::string($attribute, 'name') . ': ' . Words::string($option, 'name');
                    }
                }
            }
        }

        return array_map(fn(int $id): string => Words::plain($names[$id] ?? $this->products->name($id)) . " ({$id})", $ids);
    }
}
