<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\References;

/**
 * A record of a kind an add-on declared (a script extension's `object "ticket" { fields … }`): its data as the add-on gave it,
 * and the product, order or customer it refers to, as columns, so a deleted order takes its records with it and
 * an erased customer leaves none behind.
 */
#[ORM\Entity]
#[ORM\Table(name: 'addon_records')]
#[ORM\Index(name: 'addon_record_type', columns: ['owner', 'type', 'id'])]
#[ORM\Index(name: 'addon_record_product', columns: ['product_id'])]
#[ORM\Index(name: 'addon_record_order', columns: ['order_id'])]
#[ORM\Index(name: 'addon_record_customer', columns: ['customer_id'])]
class AddOnRecord
{
    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** @var array<string, mixed> */
    #[ORM\Column(type: 'json')]
    private array $data;

    /** Whose it is, as RecordOwner::key() writes it. */
    #[ORM\Column(length: RecordOwner::LONGEST)]
    private string $owner;

    #[ORM\Column(nullable: true)]
    #[References('products', 'CASCADE')]
    private ?int $productId = null;

    #[ORM\Column(nullable: true)]
    #[References('orders', 'CASCADE')]
    private ?int $orderId = null;

    #[ORM\Column(nullable: true)]
    private ?int $customerId = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(
        RecordOwner $owner,
        #[ORM\Column(length: 40)]
        private string $type,
        array $data,
        \DateTimeImmutable $at,
    ) {
        $this->owner = $owner->key();
        $this->createdAt = $at;
        $this->change($data, $at);
    }

    /** @param array<string, mixed> $data */
    public function change(array $data, \DateTimeImmutable $at): void
    {
        $this->data = $data;
        $this->productId = self::reference($data, 'product');
        $this->orderId = self::reference($data, 'order');
        $this->customerId = self::reference($data, 'customer');
        $this->updatedAt = $at;
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The object is not saved yet.');
    }

    public function owner(): RecordOwner
    {
        return RecordOwner::of($this->owner);
    }

    public function type(): string
    {
        return $this->type;
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->data;
    }

    /**
     * The record as an add-on sees it: its data with id, type and the moments.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data + ['id' => $this->id, 'type' => $this->type, 'created_at' => $this->createdAt->format(\DATE_ATOM), 'updated_at' => $this->updatedAt->format(\DATE_ATOM)];
    }

    /**
     * The first reference of a kind among the record's values: the record's own column for it, which the database
     * keeps in step with the product or order (deleted with it). Every reference field, the first and the others,
     * is indexed beside the record as well, and found by its field.
     *
     * @param array<string, mixed> $data
     */
    public static function reference(array $data, string $kind): ?int
    {
        foreach ($data as $value) {
            if (\is_array($value) && ($value['$ref'] ?? null) === $kind && \is_int($value['id'] ?? null)) {
                return $value['id'];
            }
        }

        return null;
    }

    /**
     * Every reference among the record's values: field → [kind, id].
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, array{string, int}>
     */
    public static function references(array $data): array
    {
        $references = [];
        foreach ($data as $field => $value) {
            if (\is_array($value) && \is_string($value['$ref'] ?? null) && \is_int($value['id'] ?? null)) {
                $references[(string) $field] = [$value['$ref'], $value['id']];
            }
        }

        return $references;
    }
}
