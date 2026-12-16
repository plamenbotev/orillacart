<?php

declare(strict_types=1);

namespace OrillaCart\Search\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * Something an indexed product can be filtered by: a category, a brand, a tag, a SKU or an option value. A term
 * or a SKU is the product's, kept once without a variant; an option is a variant's, and one the whole product
 * offers is kept with each of its variants. The indexes answer a search without reading the rows: the variants
 * with a value and their products (with the value's label, to count a filter), the values of a variant, and the
 * values of a product.
 */
#[ORM\Entity]
#[ORM\Table(name: 'search_values')]
#[ORM\Index(name: 'search_value_counted', columns: ['facet', 'value', 'variant_id', 'product_id', 'label'])]
#[ORM\Index(name: 'search_value_variant', columns: ['variant_id', 'facet', 'value'])]
#[ORM\Index(name: 'search_value_of_product', columns: ['product_id', 'facet', 'value'])]
class IndexedValue
{
    public const int MAX_FACET_LENGTH = 100;
    public const int MAX_VALUE_LENGTH = 150;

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
