<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\GoodsCustoms;
use OrillaCart\Catalog\Domain\CustomsLack;
use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Domain\Variation;

/**
 * The one place that says what customs is told of a product (design 97), and what is missing of it: the booking of a
 * parcel, the products list and the readiness check ask it.
 */
final readonly class ProductCustoms
{
    public function __construct(
        private ProductRepository $products,
        private ProductContent $content,
        private SafetyPosts $posts,
        private ProductTranslations $translations,
    ) {}

    /** What it says of a product gone meanwhile is that everything is missing. */
    public function of(int $productId, ?int $variationId = null): GoodsCustoms
    {
        $id = $this->translations->original($productId);
        $product = $this->products->find($id);
        $details = $product?->details();
        $variation = $variationId === null ? null : array_find($product?->variations() ?? [], static fn(Variation $one): bool => $one->id() === $variationId);
        $known = $this->content->identifiers([$id])[$id] ?? ['barcode' => '', 'partNumber' => ''];
        $weight = $variation?->weight() ?? $details?->weight;
        $partNumber = $variation?->partNumber() ?? self::orNull($known['partNumber']);
        $barcode = $variationId === null ? self::orNull($known['barcode']) : $variation?->barcode();
        $noBarcode = $details->noBarcode ?? false;

        return new GoodsCustoms(
            ($details->type ?? ProductType::Physical) === ProductType::Physical,
            $details?->customsCode,
            $details?->originCountry,
            $details?->customsDescription,
            $weight,
            ($variationId === null ? $details?->sku : $variation?->sku()) ?? (string) ($variationId ?? $id),
            $partNumber,
            $barcode,
            $barcode === null && $noBarcode,
            self::lacks($details?->customsCode, $details?->originCountry, $details?->customsDescription, $weight, $partNumber, $barcode, $noBarcode),
        );
    }

    /**
     * The products sent to customers that lack something, themselves or a variation of theirs. A bundle is declared by
     * its parts, so it lacks nothing itself.
     *
     * @return list<int> by id
     */
    public function lacking(bool $publishedOnly = false): array
    {
        $rows = $this->products->goodsForCustoms();
        if ($publishedOnly) {
            $published = array_flip($this->posts->published(array_column($rows, 'id')));
            $rows = array_values(array_filter($rows, static fn(array $row): bool => isset($published[$row['id']])));
        }
        $known = $this->content->identifiers(array_column($rows, 'id'));
        $lacking = [];
        foreach ($rows as $row) {
            $partNumber = self::orNull($known[$row['id']]['partNumber'] ?? '');
            // Sold by its variations, it is they that are sent.
            $sent = $row['variations'] === []
                ? [['weight' => null, 'barcode' => self::orNull($known[$row['id']]['barcode'] ?? ''), 'partNumber' => null]]
                : $row['variations'];
            if (array_any($sent, static fn(array $one): bool => self::lacks($row['code'], $row['origin'], $row['description'], $one['weight'] ?? $row['weight'], $one['partNumber'] ?? $partNumber, $one['barcode'], $row['noBarcode']) !== [])) {
                $lacking[] = $row['id'];
            }
        }

        return $lacking;
    }

    /** @return list<CustomsLack> */
    private static function lacks(?string $code, ?string $origin, ?string $description, ?string $weight, ?string $partNumber, ?string $barcode, bool $noBarcode): array
    {
        return array_values(array_filter([
            $code === null ? CustomsLack::Code : null,
            $origin === null ? CustomsLack::Origin : null,
            $description === null ? CustomsLack::Description : null,
            $weight === null || (float) $weight <= 0 ? CustomsLack::Weight : null,
            $partNumber === null && $barcode === null ? CustomsLack::PartNumber : null,
            $barcode === null && !$noBarcode ? CustomsLack::Barcode : null,
        ], static fn(?CustomsLack $lack): bool => $lack !== null));
    }

    private static function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
