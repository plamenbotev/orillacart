<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Catalog\Application\ProductSafety;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Application\SafetyPosts;
use OrillaCart\Catalog\Domain\Maker;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductIdentifiers;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\AddressChoices;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductForBlock;
use OrillaCart\Storefront\Infrastructure\WordPress\ProductParts;

/**
 * What the EU's product safety rules ask an offer to show (design 96): the maker, who answers for the product in the
 * EU, what identifies it, its warnings and its instruction files. A bundle with no maker of its own shows its parts'.
 * Nothing for a product with none of it.
 *
 * @phpstan-type Company array{name: string, address: list<string>, contact: string, email: bool}
 */
final readonly class ProductSafetyBlock implements BlockDefinition
{
    public const string NAME = 'orillacart/product-safety';

    public function __construct(
        private ProductParts $parts,
        private ProductSafety $safety,
        private SafetyPosts $posts,
        private ProductService $products,
        private AddressChoices $countries,
        private TemplateRenderer $templates,
    ) {}

    public static function name(): string
    {
        return self::NAME;
    }

    public function render(array $attributes, BlockContext $context): string
    {
        $id = ProductForBlock::id($attributes, $context);
        if ($id === null || $this->parts->offer($id) === null) {
            return '';
        }
        $items = array_values(array_filter([$this->item($id, null), ...$this->ofParts($id)], static fn(?array $item): bool => $item !== null));

        return $items === [] ? '' : $this->templates->render('storefront/_product_safety.html.twig', ['items' => $items]);
    }

    /** @return list<array<string, mixed>|null> its parts', for a bundle that names no maker itself */
    private function ofParts(int $id): array
    {
        $bundle = $this->products->product($id)->bundle;
        if ($bundle === null || $this->safety->of($id)->maker !== null) {
            return [];
        }

        return array_map(fn(int $part): ?array => $this->item($part, $this->products->product($part)->name), array_values(array_unique(array_column($bundle->items, 'product_id'))));
    }

    /**
     * @param string|null $name a bundle's part, by its name; null for the product of the page
     *
     * @return array<string, mixed>|null null with nothing to show
     */
    private function item(int $id, ?string $name): ?array
    {
        $safety = $this->safety->of($id);
        $words = $this->posts->words($id);
        if ($safety->maker === null && $safety->responsible === null && $words->warnings === '' && $words->files === []) {
            return null;
        }

        return [
            'name' => $name,
            'maker' => $this->company($safety->maker),
            'responsible' => $this->company($safety->responsible),
            'part_number' => ProductIdentifiers::mpnOf($id),
            'barcode' => ProductIdentifiers::gtinOf($id),
            'warnings' => $words->warnings,
            'files' => $words->files,
        ];
    }

    /** @return Company|null */
    private function company(?Maker $company): ?array
    {
        return $company === null ? null : [
            'name' => $company->name(),
            'address' => [...explode("\n", $company->address()), $this->countries->countryName($company->country())],
            'contact' => $company->contact(),
            'email' => str_contains($company->contact(), '@') && !str_starts_with(strtolower($company->contact()), 'http'),
        ];
    }
}
