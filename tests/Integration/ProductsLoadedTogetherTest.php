<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Domain\Attribute;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;

/**
 * PLAN 1028: a list's products are loaded together with what their offers read, and what that costs follows the
 * products asked for, not the size of the catalogue. Loading two products without an attribute set once walked
 * every attribute that belongs to a product, those of all the others too.
 */
final class ProductsLoadedTogetherTest extends RestTestCase
{
    /** Enough attributes of other products for the database to prefer walking them all to looking each up. */
    private const int OTHERS = 5000;

    /** @var list<int> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        parent::tearDown();
    }

    public function testLoadingProductsDoesNotWalkTheAttributesOfTheOthers(): void
    {
        $mug = $this->product('Mug', [['name' => 'Colour', 'options' => [['name' => 'Red']]]]);
        $cup = $this->product('Cup', [['name' => 'Colour', 'options' => [['name' => 'Blue']]]]);
        // The attributes of ten other products, five hundred each: removed with them, as the table's foreign key
        // has it.
        [$products, $entities] = $this->repository();
        $digits = '(SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
        $table = $entities->getClassMetadata(Attribute::class)->getTableName();
        for ($other = 1; $other <= 10; ++$other) {
            $made = $entities->getConnection()->executeStatement(
                "INSERT INTO {$table} (name, required, price_hidden, position, product_id, in_specifications)
                 SELECT 'Choice', 0, 0, 0, ?, 1 FROM {$digits} a, {$digits} b, {$digits} c WHERE c.n < 5",
                [$this->product("Other {$other}", [])],
            );
            self::assertSame(self::OTHERS / 10, $made);
        }
        $entities->getConnection()->executeQuery("ANALYZE TABLE {$table}")->fetchAllAssociative();

        $entities->clear();
        $before = $this->rowsRead($entities);
        $loaded = $products->findMany([$mug, $cup]);
        $read = $this->rowsRead($entities) - $before;

        self::assertCount(2, $loaded);
        self::assertLessThan(self::OTHERS, $read, 'the rows read are those of the two products');
    }

    public function testTheSetsOfLoadedProductsComeWithTheirAttributes(): void
    {
        $created = $this->request('POST', '/attribute-sets', ['name' => 'Clothing ' . uniqid(), 'attributes' => [
            ['name' => 'Size', 'required' => true, 'options' => [['name' => 'S'], ['name' => 'M']]],
        ]], nonce: true);
        self::assertSame(201, $created->get_status());
        $set = $created->get_data();
        self::assertIsArray($set);
        self::assertIsInt($set['id']);
        try {
            $shirt = $this->product('Shirt', [['name' => 'Gift wrap', 'options' => [['name' => 'Yes']]]], [$set['id']]);
            $plain = $this->product('Plain', []);

            [$products, $entities] = $this->repository();
            $entities->clear();
            $names = [];
            foreach ($products->findMany([$shirt, $plain]) as $product) {
                foreach ($product->attributes() as $attribute) {
                    $names[$product->id()][$attribute->name()] = \count($attribute->options());
                }
            }

            self::assertSame([$shirt => ['Size' => 2, 'Gift wrap' => 1]], $names);
        } finally {
            $this->request('DELETE', "/attribute-sets/{$set['id']}", nonce: true);
        }
    }

    /**
     * @param list<array<string, mixed>> $attributes
     * @param list<int>                  $sets
     */
    private function product(string $title, array $attributes, array $sets = []): int
    {
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $title, 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->posts[] = $post;
        $saved = $this->request('PUT', "/products/{$post}", ['price' => '10', 'stock_mode' => 'always_available', 'attributes' => $attributes, 'set_ids' => $sets], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));

        return $post;
    }

    /**
     * @return array{ProductRepository, EntityManagerInterface}
     */
    private function repository(): array
    {
        $service = self::kernel()->container()->get(ProductService::class);
        self::assertInstanceOf(ProductService::class, $service);
        $products = new \ReflectionProperty($service, 'products')->getValue($service);
        self::assertInstanceOf(ProductRepository::class, $products);
        $entities = new \ReflectionProperty($products, 'entityManager')->getValue($products);
        self::assertInstanceOf(EntityManagerInterface::class, $entities);

        return [$products, $entities];
    }

    /** The rows this connection has read by walking an index or a table, as the database counts them. */
    private function rowsRead(EntityManagerInterface $entities): int
    {
        $read = 0;
        foreach ($entities->getConnection()->fetchAllKeyValue("SHOW SESSION STATUS WHERE Variable_name IN ('Handler_read_next', 'Handler_read_rnd_next')") as $count) {
            $read += is_numeric($count) ? (int) $count : 0;
        }

        return $read;
    }
}
