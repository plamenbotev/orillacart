<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\Doctrine;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Domain\Attribute;
use OrillaCart\Catalog\Domain\AttributeOption;
use OrillaCart\Catalog\Domain\AttributeSet;
use OrillaCart\Catalog\Domain\Bundle;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Domain\ClaimedSku;
use OrillaCart\Catalog\Domain\DownloadFile;
use OrillaCart\Catalog\Domain\MarkedProduct;
use OrillaCart\Catalog\Domain\PriceVisibility;
use OrillaCart\Catalog\Domain\Product;
use OrillaCart\Catalog\Domain\ProductCriteria;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Domain\ProductType;
use OrillaCart\Catalog\Domain\StockMode;
use OrillaCart\Catalog\Domain\Variation;
use OrillaCart\Shared\Domain\MeasureConversion;

final readonly class DoctrineProductRepository implements ProductRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function find(int $id): ?Product
    {
        return $this->entityManager->find(Product::class, $id);
    }

    public function findMany(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<Product> $products */
        $products = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Product::class, 'p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
        if (\count($products) > 1) {
            // A list's offers read every product's variations, attributes, sets and files: one query for each kind
            // fills them for all, rather than several queries a product. Ordered as the lazy loads order them.
            $fill = fn(string $joins, string $order): mixed => $this->entityManager->createQuery(
                "SELECT p, {$joins} FROM " . Product::class . " p {$order}",
            )->setParameter('ids', $ids)->getResult();
            $fill('v, vo', 'LEFT JOIN p.variations v LEFT JOIN v.options vo WHERE p.id IN (:ids) ORDER BY v.id ASC');
            $fill('a, ao', 'LEFT JOIN p.attributes a LEFT JOIN a.options ao WHERE p.id IN (:ids) ORDER BY a.id ASC, ao.position ASC, ao.id ASC');
            // The sets first, then the attributes of those sets alone, asked for by the sets' ids. Joined to the
            // products in one query, a product without a set looked for the attributes of no set, and MariaDB
            // then walked every attribute that belongs to a product: the whole catalogue's (PLAN 1028).
            $fill('s', 'LEFT JOIN p.sets s WHERE p.id IN (:ids) ORDER BY s.id ASC');
            $sets = [];
            foreach ($products as $product) {
                foreach ($product->sets() as $set) {
                    $sets[(int) $set->id()] = true;
                }
            }
            if ($sets !== []) {
                $this->entityManager->createQuery(
                    'SELECT s, sa, sao FROM ' . AttributeSet::class . ' s LEFT JOIN s.attributes sa LEFT JOIN sa.options sao WHERE s.id IN (:sets) ORDER BY s.id ASC, sa.id ASC, sao.position ASC, sao.id ASC',
                )->setParameter('sets', array_keys($sets))->getResult();
            }
            $fill('d', 'LEFT JOIN p.downloads d WHERE p.id IN (:ids) ORDER BY d.id ASC');
        }

        return $products;
    }

    public function withSku(string $sku): ?array
    {
        $product = $this->entityManager->createQueryBuilder()
            ->select('p.id')
            ->from(Product::class, 'p')
            ->where('p.sku = :sku')
            ->setParameter('sku', $sku)
            ->setMaxResults(1)
            ->getQuery()
            ->getSingleColumnResult();
        if (is_numeric($product[0] ?? null)) {
            return [(int) $product[0], null];
        }
        $variation = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(v.product) AS product, v.id AS variation')
            ->from(Variation::class, 'v')
            ->where('v.sku = :sku')
            ->setParameter('sku', $sku)
            ->setMaxResults(1)
            ->getQuery()
            ->getScalarResult();
        $row = $variation[0] ?? null;

        return \is_array($row) && is_numeric($row['product'] ?? null) && is_numeric($row['variation'] ?? null) ? [(int) $row['product'], (int) $row['variation']] : null;
    }

    public function idsWithSku(string $text): array
    {
        $like = '%' . addcslashes($text, '%_\\') . '%';
        $products = $this->entityManager->createQueryBuilder()
            ->select('p.id')
            ->from(Product::class, 'p')
            ->where('p.sku LIKE :sku')
            ->setParameter('sku', $like)
            ->getQuery()
            ->getSingleColumnResult();
        $variations = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(v.product)')
            ->from(Variation::class, 'v')
            ->where('v.sku LIKE :sku')
            ->setParameter('sku', $like)
            ->getQuery()
            ->getSingleColumnResult();

        $ids = [];
        foreach ([...$products, ...$variations] as $id) {
            if (is_numeric($id)) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    public function options(?string $text, int $offset, int $limit): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->from(AttributeOption::class, 'o')
            ->join('o.attribute', 'a')
            ->leftJoin('a.set', 's')
            ->leftJoin('a.product', 'p');
        if ($text !== null && $text !== '') {
            $query->where('o.name LIKE :text OR a.name LIKE :text OR s.name LIKE :text')
                ->setParameter('text', '%' . addcslashes($text, '%_\\') . '%');
        }
        $total = (int) (clone $query)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        /** @var list<AttributeOption> $options */
        $options = $query->select('o', 'a')
            ->orderBy('s.name')
            ->addOrderBy('p.id')
            ->addOrderBy('a.position')
            ->addOrderBy('o.position')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return [$options, $total];
    }

    public function existing(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return self::intList($this->entityManager->createQueryBuilder()
            ->select('p.id')
            ->from(Product::class, 'p')
            ->where('p.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getSingleColumnResult());
    }

    public function ids(int $afterId, int $limit): array
    {
        return self::intList($this->entityManager->createQueryBuilder()
            ->select('p.id')
            ->from(Product::class, 'p')
            ->where('p.id > :after')
            ->setParameter('after', $afterId)
            ->orderBy('p.id')
            ->setMaxResults($limit)
            ->getQuery()
            ->getSingleColumnResult());
    }

    public function idsOfferingOption(int $optionId): array
    {
        $option = $this->entityManager->find(AttributeOption::class, $optionId);
        if ($option === null) {
            return [];
        }
        $attribute = $option->attribute();
        $product = $attribute->product();
        $set = $attribute->set();

        return $product !== null ? [$product->id()] : ($set !== null ? $this->idsUsingSet($set->id()) : []);
    }

    public function optionsWithIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        /** @var list<AttributeOption> */
        return $this->entityManager->createQueryBuilder()
            ->select('o', 'a')
            ->from(AttributeOption::class, 'o')
            ->join('o.attribute', 'a')
            ->where('o.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }

    public function highestLowStockThreshold(): ?int
    {
        $highest = null;
        foreach ([Product::class, Variation::class] as $entity) {
            $most = $this->entityManager->createQueryBuilder()
                ->select('MAX(e.lowStockThreshold)')
                ->from($entity, 'e')
                ->getQuery()
                ->getSingleScalarResult();
            if (is_numeric($most)) {
                $highest = max($highest ?? 0, (int) $most);
            }
        }

        return $highest;
    }

    public function attributeNames(): array
    {
        $names = $this->entityManager->createQueryBuilder()
            ->select('DISTINCT a.name')
            ->from(Attribute::class, 'a')
            ->orderBy('a.name')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_filter($names, \is_string(...)));
    }

    public function idsUsingSet(int $setId): array
    {
        return self::intList($this->entityManager->createQueryBuilder()
            ->select('p.id')
            ->from(Product::class, 'p')
            ->join('p.sets', 's')
            ->where('s.id = :set')
            ->setParameter('set', $setId)
            ->orderBy('p.id')
            ->getQuery()
            ->getSingleColumnResult());
    }

    public function bundlesHolding(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $metadata = $this->entityManager->getClassMetadata(Product::class);
        $table = $metadata->getTableName();
        $id = $metadata->getColumnName('id');
        $bundle = $metadata->getColumnName('bundle');
        $ids = [];
        // An item is an object of the bundle's items list: {"product_id": 12, ...}.
        foreach (array_chunk(array_values(array_unique($productIds)), 100) as $chunk) {
            $holds = implode(' OR ', array_fill(0, \count($chunk), "JSON_CONTAINS({$bundle}, ?, '\$.items')"));
            $found = $this->entityManager->getConnection()->fetchFirstColumn(
                "SELECT {$id} FROM {$table} WHERE {$bundle} IS NOT NULL AND ({$holds})",
                array_map(static fn(int $productId): string => json_encode(['product_id' => $productId], \JSON_THROW_ON_ERROR), $chunk),
            );
            foreach ($found as $bundleId) {
                if (is_numeric($bundleId)) {
                    $ids[(int) $bundleId] = true;
                }
            }
        }
        $ids = array_keys($ids);
        sort($ids);

        return $ids;
    }

    public function idsMatching(ProductCriteria $criteria): array
    {
        $query = $this->entityManager->createQueryBuilder()->select('p.id')->from(Product::class, 'p')->orderBy('p.id');
        $variations = 'SELECT 1 FROM ' . Variation::class . ' %1$s WHERE %1$s.product = p';
        $anyVariation = static fn(string $alias, string $condition): string => \sprintf('EXISTS (' . $variations . ' AND (%2$s))', $alias, str_replace('{v}', $alias, $condition));
        $noVariations = static fn(string $alias): string => 'NOT EXISTS (' . \sprintf($variations, $alias) . ')';
        $onSale = '{v}.pricing.salePrice IS NOT NULL AND ({v}.pricing.saleFrom IS NULL OR {v}.pricing.saleFrom <= :now) AND ({v}.pricing.saleUntil IS NULL OR {v}.pricing.saleUntil > :now)';
        $charged = 'CASE WHEN ' . $onSale . ' THEN {v}.pricing.salePrice ELSE {v}.pricing.price END';
        $usesNow = false;

        match ($criteria->kind) {
            ProductCriteria::SHIPS => $query->andWhere('p.type = :type')->setParameter('type', ProductType::Physical->value),
            ProductCriteria::DOES_NOT_SHIP => $query->andWhere('p.type = :type')->setParameter('type', ProductType::Virtual->value),
            ProductCriteria::WITH_VARIATIONS => $query->andWhere(\sprintf('EXISTS (' . $variations . ')', 'kv')),
            ProductCriteria::BUNDLE => $query->andWhere('p.bundle IS NOT NULL'),
            ProductCriteria::WITH_DOWNLOADS => $query->andWhere('EXISTS (SELECT 1 FROM ' . DownloadFile::class . ' d WHERE d.product = p)'),
            default => null,
        };
        switch ($criteria->shown) {
            case ProductCriteria::FEATURED:
                $query->andWhere('p.featured = true');
                break;
            case ProductCriteria::NOT_PURCHASABLE:
                $query->andWhere('p.purchasable = false');
                break;
            case ProductCriteria::PRICE_HIDDEN:
                $query->andWhere($criteria->shopHidesPrices ? 'p.priceVisibility IN (:hidden)' : 'p.priceVisibility = :hidden')
                    ->setParameter('hidden', $criteria->shopHidesPrices ? [PriceVisibility::Hidden->value, PriceVisibility::Shop->value] : PriceVisibility::Hidden->value);
                break;
            case ProductCriteria::ON_SALE:
                $query->andWhere('(' . str_replace('{v}', 'p', $onSale) . ') OR ' . $anyVariation('sv', $onSale));
                $usesNow = true;
                break;
        }
        foreach (['>=' => $criteria->minPrice, '<=' => $criteria->maxPrice] as $operator => $price) {
            if ($price === null) {
                continue;
            }
            $name = $operator === '>=' ? 'min' : 'max';
            $query->andWhere(\sprintf('(%s AND %s %s :%s) OR %s', $noVariations($name . 'n'), str_replace('{v}', 'p', $charged), $operator, $name, $anyVariation($name . 'v', "{$charged} {$operator} :{$name}")))
                ->setParameter($name, $price->toFixed());
            $usesNow = true;
        }
        if ($criteria->shippingClass !== null) {
            $criteria->shippingClass === 0
                ? $query->andWhere('p.shippingClassId IS NULL')
                : $query->andWhere('p.shippingClassId = :class')->setParameter('class', $criteria->shippingClass);
        }
        if ($criteria->attributeSet !== null) {
            $query->andWhere(':set MEMBER OF p.sets')->setParameter('set', $criteria->attributeSet);
        }
        match ($criteria->missing) {
            ProductCriteria::NO_SKU => $query->andWhere('p.sku IS NULL OR ' . $anyVariation('mv', '{v}.sku IS NULL')),
            // A bundle priced by its items has no price of its own to miss.
            ProductCriteria::NO_PRICE => $query->andWhere('(' . $noVariations('mn') . ' AND p.pricing.price = 0 AND (p.bundle IS NULL OR p.id IN (:fixed))) OR ' . $anyVariation('mv', '{v}.pricing.price = 0'))
                ->setParameter('fixed', [0, ...array_column(array_filter($this->bundles(), static fn(array $row): bool => $row['bundle']->pricing === Bundle::FIXED), 'product')]),
            // A variation without its own weight has its product's.
            ProductCriteria::NO_WEIGHT => $query->andWhere('p.type = :type AND p.bundle IS NULL AND p.weight IS NULL')
                ->andWhere($noVariations('mn') . ' OR ' . $anyVariation('mv', '{v}.weight IS NULL'))
                ->setParameter('type', ProductType::Physical->value),
            default => null,
        };
        if ($criteria->addOnMark !== null) {
            $query->andWhere('EXISTS (SELECT 1 FROM ' . MarkedProduct::class . ' am WHERE am.productId = p.id AND am.mark = :addOnMark)')
                ->setParameter('addOnMark', $criteria->addOnMark);
        }
        if ($usesNow) {
            $query->setParameter('now', $criteria->now, 'datetime_immutable');
        }

        return self::intList($query->getQuery()->getSingleColumnResult());
    }

    public function mark(int $productId, string $mark): bool
    {
        // Checked as the entity checks it, before the mark is written in its place.
        new MarkedProduct($productId, $mark);

        return $this->marks()->mark($productId, $mark);
    }

    public function unmark(int $productId, string $mark): void
    {
        $this->marks()->unmark($productId, $mark);
    }

    public function isMarked(int $productId, string $mark): bool
    {
        return $this->marks()->isMarked($productId, $mark);
    }

    private function marks(): MarkRows
    {
        return new MarkRows($this->entityManager, Product::class, MarkedProduct::class, 'productId');
    }

    public function stockedItems(): array
    {
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.id AS product', 'v.id AS variation', 'p.stockMode AS productMode', 'v.stockMode AS variationMode')
            ->from(Product::class, 'p')
            ->leftJoin('p.variations', 'v')
            ->where('p.bundle IS NULL')
            ->orderBy('p.id')
            ->addOrderBy('v.id')
            ->getQuery()
            ->getArrayResult();
        $items = [];
        foreach ($rows as $row) {
            if (!\is_array($row) || !is_numeric($row['product'] ?? null)) {
                continue;
            }
            $variation = is_numeric($row['variation'] ?? null) ? (int) $row['variation'] : null;
            $own = static fn(mixed $mode): ?StockMode => $mode instanceof StockMode ? $mode : StockMode::tryFrom(\is_string($mode) ? $mode : '');
            $productMode = $own($row['productMode'] ?? null);
            // A product not available as a whole sells none of its variations.
            $mode = $variation === null || $productMode === StockMode::Unavailable ? $productMode : $own($row['variationMode'] ?? null);
            if ($mode !== null) {
                $items[] = ['product' => (int) $row['product'], 'variation' => $variation, 'mode' => $mode];
            }
        }

        return $items;
    }

    public function bundles(): array
    {
        /** @var list<Product> $products */
        $products = $this->entityManager->createQueryBuilder()
            ->select('p')
            ->from(Product::class, 'p')
            ->where('p.bundle IS NOT NULL')
            ->orderBy('p.id')
            ->getQuery()
            ->getResult();
        $bundles = [];
        foreach ($products as $product) {
            $bundle = $product->bundle();
            if ($bundle !== null) {
                $bundles[] = ['product' => $product->id(), 'mode' => $product->details()->stockMode, 'bundle' => $bundle];
            }
        }

        return $bundles;
    }

    public function findByVariation(int $variationId): ?Product
    {
        return $this->entityManager->find(Variation::class, $variationId)?->product();
    }

    /**
     * Saves the product and the SKUs it and its variations have, together: one the database already holds for
     * another product or variation is refused, and the transaction it runs in goes with the refusal. It begins no
     * transaction of its own (PLAN 1149): the work that saves it runs in the shop's, so what it does around the save
     * is kept with it, and a product another changed meanwhile is refused as ChangedMeanwhile.
     *
     * @throws CatalogRuleViolation for a SKU another has, as when two saves took it at once
     */
    public function save(Product $product): void
    {
        try {
            $this->entityManager->persist($product);
            $this->entityManager->flush();
            $this->claimSkus($product);
        } catch (UniqueConstraintViolationException $e) {
            throw new CatalogRuleViolation('Another product or variation has one of these SKUs.', 'orillacart_duplicate_sku', $e);
        }
    }

    private function claimSkus(Product $product): void
    {
        $table = $this->entityManager->getClassMetadata(ClaimedSku::class)->getTableName();
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement("DELETE FROM {$table} WHERE product_id = ?", [$product->id()]);
        $claims = [];
        if ($product->details()->sku !== null) {
            $claims[] = [$product->details()->sku, $product->id(), null];
        }
        foreach ($product->variations() as $variation) {
            if ($variation->sku() !== null) {
                $claims[] = [$variation->sku(), $product->id(), $variation->id()];
            }
        }
        foreach ($claims as $claim) {
            $connection->executeStatement("INSERT INTO {$table} (sku, product_id, variation_id) VALUES (?, ?, ?)", $claim);
        }
    }

    public function remove(Product $product): void
    {
        $this->entityManager->remove($product);
        $this->entityManager->flush();
    }

    /**
     * Statements over the two tables instead of an entity each: they keep within one transaction and a request's
     * time on a catalog of tens of thousands. Each row they change moves its version, as a save would (design 79),
     * so a copy loaded before is refused when saved, and each product's updatedAt, so the editor open on one says
     * it changed meanwhile rather than save its measures in the old unit. Converted by MeasureConversion's rule, as measuredIn()
     * converts one product (MeasureSql). The copies the request loaded already are read again.
     */
    public function convertMeasures(float $weightFactor, float $lengthFactor, \DateTimeImmutable $at): void
    {
        $connection = $this->entityManager->getConnection();
        foreach ([Product::class, Variation::class] as $entity) {
            $metadata = $this->entityManager->getClassMetadata($entity);
            $column = static fn(string $field): string => $connection->quoteSingleIdentifier($metadata->getColumnName($field));
            $sides = array_map(static fn(string $field): string => $column($field) . ' = ' . MeasureSql::scaled($column($field), 'length'), ['length', 'width', 'height']);
            $set = [$column('weight') . ' = ' . MeasureSql::scaled($column('weight'), 'weight'), ...$sides, \sprintf('%1$s = %1$s + 1', $column('version'))];
            $measured = implode(' OR ', array_map(static fn(string $field): string => $column($field) . ' IS NOT NULL', ['weight', 'length', 'width', 'height']));
            $parameters = ['weight' => MeasureConversion::factor($weightFactor), 'length' => MeasureConversion::factor($lengthFactor)];
            if ($entity === Product::class) {
                // Every product, as a variation's measures are its product's details too.
                $set[] = \sprintf('%1$s = GREATEST(:at, %1$s + 1)', $column('updatedAt'));
                $measured = '1 = 1';
                $parameters['at'] = (int) $at->format('Uu');
            }
            $connection->executeStatement(\sprintf('UPDATE %s SET %s WHERE %s', $metadata->getTableName(), implode(', ', $set), $measured), $parameters);
        }
        // What the request loaded before is read again, so it is not saved, nor shown, in the old unit.
        $loaded = $this->entityManager->getUnitOfWork()->getIdentityMap();
        foreach ([Product::class, Variation::class] as $entity) {
            foreach ($loaded[$entity] ?? [] as $copy) {
                $this->entityManager->refresh($copy);
            }
        }
    }

    public function countTaxedBy(int $taxGroupId): int
    {
        return $this->entityManager->getRepository(Product::class)->count(['taxGroupId' => $taxGroupId]);
    }

    public function underSafetyRules(): array
    {
        /** @var list<array{id: int, maker: ?int, responsible: ?int, bundle: int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.id AS id', 'p.makerId AS maker', 'p.responsibleId AS responsible', 'CASE WHEN p.bundle IS NULL THEN 0 ELSE 1 END AS bundle')
            ->from(Product::class, 'p')
            ->where('p.type = :type AND p.safetyExemption IS NULL')
            ->setParameter('type', ProductType::Physical->value)
            ->orderBy('p.id')
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'maker' => $row['maker'] === null ? null : (int) $row['maker'], 'responsible' => $row['responsible'] === null ? null : (int) $row['responsible'], 'bundle' => (int) $row['bundle'] === 1], $rows);
    }

    public function goodsForCustoms(): array
    {
        /** @var list<array{product: int, weight: ?string, barcode: ?string, partNumber: ?string}> $variations */
        $variations = $this->entityManager->createQueryBuilder()
            ->select('IDENTITY(v.product) AS product', 'v.weight AS weight', 'v.barcode AS barcode', 'v.partNumber AS partNumber')
            ->from(Variation::class, 'v')
            ->orderBy('v.id')
            ->getQuery()
            ->getScalarResult();
        $of = [];
        foreach ($variations as $row) {
            $of[(int) $row['product']][] = ['weight' => $row['weight'], 'barcode' => $row['barcode'], 'partNumber' => $row['partNumber']];
        }
        /** @var list<array{id: int, code: ?string, origin: ?string, description: ?string, weight: ?string, noBarcode: bool|int|string}> $rows */
        $rows = $this->entityManager->createQueryBuilder()
            ->select('p.id AS id', 'p.customsCode AS code', 'p.originCountry AS origin', 'p.customsDescription AS description', 'p.weight AS weight', 'p.noBarcode AS noBarcode')
            ->from(Product::class, 'p')
            ->where('p.type = :type AND p.bundle IS NULL')
            ->setParameter('type', ProductType::Physical->value)
            ->orderBy('p.id')
            ->getQuery()
            ->getScalarResult();

        return array_map(static fn(array $row): array => ['id' => (int) $row['id'], 'code' => $row['code'], 'origin' => $row['origin'], 'description' => $row['description'], 'weight' => $row['weight'], 'noBarcode' => (bool) $row['noBarcode'], 'variations' => $of[(int) $row['id']] ?? []], $rows);
    }

    public function countNamingMaker(int $makerId): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(p.id)')
            ->from(Product::class, 'p')
            ->where('p.makerId = :maker OR p.responsibleId = :maker')
            ->setParameter('maker', $makerId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function forgetShippingClass(int $shippingClassId): void
    {
        foreach ($this->entityManager->getRepository(Product::class)->findBy(['shippingClassId' => $shippingClassId]) as $product) {
            $product->leaveShippingClass();
        }
        $this->entityManager->flush();
    }

    public function isSkuTaken(string $sku, ?int $exceptProductId = null, ?int $exceptVariationId = null): bool
    {
        // One statement on the table of SKUs, where products' and variations' are side by side.
        $table = $this->entityManager->getClassMetadata(ClaimedSku::class)->getTableName();

        $count = $this->entityManager->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM {$table} WHERE sku = ? AND NOT (product_id <=> ? AND variation_id IS NULL) AND NOT (variation_id <=> ?)",
            [$sku, $exceptProductId ?? -1, $exceptVariationId ?? -1],
        );

        return is_numeric($count) && (int) $count > 0;
    }

    public function isAnyOptionUsedByVariations(array $optionIds): bool
    {
        if ($optionIds === []) {
            return false;
        }

        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(v.id)')
            ->from(Variation::class, 'v')
            ->join('v.options', 'o')
            ->where('o.id IN (:options)')
            ->setParameter('options', $optionIds)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function isSetUsedByVariations(AttributeSet $set): bool
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(v.id)')
            ->from(Variation::class, 'v')
            ->join('v.options', 'o')
            ->join('o.attribute', 'a')
            ->where('a.set = :set')
            ->setParameter('set', $set)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function lockedUpdatedAt(int $id): ?string
    {
        $found = $this->entityManager->createQuery('SELECT p.updatedAt FROM ' . Product::class . ' p WHERE p.id = :id')
            ->setParameter('id', $id)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getScalarResult();
        $value = \is_array($found[0] ?? null) ? ($found[0]['updatedAt'] ?? null) : null;

        return is_numeric($value) ? Product::stamp((int) $value) : null;
    }

    /**
     * @param array<mixed> $column
     *
     * @return list<int>
     */
    private static function intList(array $column): array
    {
        return array_values(array_map(intval(...), array_filter($column, is_numeric(...))));
    }
}
