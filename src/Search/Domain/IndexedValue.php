<?php

declare(strict_types=1);

namespace OrillaCart\Search\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * Something an indexed product can be filtered by: a category, a brand, a tag, a SKU or an option value. A term
 * or a SKU is the product's, kept once without a variant; an option is a variant's, and one the whole product
 * offers is kept with each of its variants, and each of a variant's values carries the variant's price and whether
 * it is in stock (PLAN 1032). The indexes answer a search without reading the rows: the variants with a value and
 * their products (with the value's spelling, the stock and the price, to count a filter), the values of a variant,
 * and the values of a product. The whole label is not in them: with it the index was longer than a database of 8 KB
 * pages takes (1536 bytes, PLAN 1340).
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'search_values')]
#[ORM\Index(name: 'search_value_filtered', columns: ['facet', 'value', 'variant_id', 'product_id', 'spelling', 'in_stock', 'price'])]
#[ORM\Index(name: 'search_value_variant', columns: ['variant_id', 'facet', 'value'])]
#[ORM\Index(name: 'search_value_of_product', columns: ['product_id', 'facet', 'value'])]
class IndexedValue
{
    public const int MAX_FACET_LENGTH = 100;
    public const int MAX_VALUE_LENGTH = 150;
    public const int SPELLING_LENGTH = 40;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column]
        private int $productId,
        #[ORM\Column(nullable: true)]
        private ?int $variantId,
        #[ORM\Column(length: self::MAX_FACET_LENGTH)]
        private string $facet,
        #[ORM\Column(length: self::MAX_VALUE_LENGTH)]
        private string $value,
        #[ORM\Column(length: 255)]
        private string $label,
        /** @var array<string, string>|null the label in the site's other languages, by locale, where it differs */
        #[ORM\Column(type: 'json', nullable: true)]
        private ?array $labels = null,
        /** The variant's price; none for a value of the whole product. */
        #[ORM\Column(type: 'decimal', precision: 12, scale: 4, nullable: true)]
        private ?string $price = null,
        /** Whether the variant is in stock; never for a value of the whole product. */
        #[ORM\Column(options: ['default' => false])]
        private bool $inStock = false,
        /** How the label starts, in the index a count reads: it tells "M" from "m", spellings of one value. */
        #[ORM\Column(length: self::SPELLING_LENGTH, options: ['default' => ''])]
        private string $spelling = '',
    ) {}

    public function id(): ?int
    {
        return $this->id;
    }

    public function value(): string
    {
        return $this->value;
    }

    public function label(): string
    {
        return $this->label;
    }
}
