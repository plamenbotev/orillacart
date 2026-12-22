<?php

declare(strict_types=1);

namespace OrillaCart\Records\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * One indexed value: of a field an add-on declared on one of the shop's own records,
 * or of an indexed field of an add-on's object, so a query filters and sorts by it in the database. Text,
 * number and date columns, the one the field's kind fills.
 */
#[ORM\Entity]
#[ORM\Table(name: 'addon_fields')]
#[ORM\UniqueConstraint(name: 'addon_field_record', columns: ['owner', 'kind', 'record_id', 'field'])]
#[ORM\Index(name: 'addon_field_text', columns: ['owner', 'kind', 'field', 'value_text'])]
#[ORM\Index(name: 'addon_field_number', columns: ['owner', 'kind', 'field', 'value_number'])]
#[ORM\Index(name: 'addon_field_date', columns: ['owner', 'kind', 'field', 'value_date'])]
class AddOnField
{
    public const string OBJECT = 'object';
    public const int MAX_TEXT = 191;
    /** Where an amount of money is in its value, its currency beside it. */
    public const string MONEY = '$money';

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: self::MAX_TEXT, nullable: true)]
    private ?string $valueText = null;

    #[ORM\Column(type: 'decimal', precision: 19, scale: 4, nullable: true)]
    private ?string $valueNumber = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $valueDate = null;

    /** @var array<string, mixed>|null the whole value, for a field on a product, order or customer */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $value = null;

    /** Whose it is, as RecordOwner::key() writes it. */
    #[ORM\Column(length: RecordOwner::LONGEST)]
    private string $owner;

    public function __construct(
        RecordOwner $owner,
        /** `object`, or the shop's kind: `product`, `order`, `customer`. */
        #[ORM\Column(length: 20)]
        private string $kind,
        /** The object's id, or the product's, order's or customer's. */
        #[ORM\Column]
        private int $recordId,
        #[ORM\Column(length: 60)]
        private string $field,
        mixed $value,
    ) {
        $this->owner = $owner->key();
        $this->set($value);
    }

    public function set(mixed $value): void
    {
        $this->value = ['v' => $value];
        $this->valueText = null;
        $this->valueNumber = null;
        $this->valueDate = null;
        if (\is_bool($value)) {
            $this->valueNumber = $value ? '1' : '0';
        } elseif (\is_int($value) || \is_float($value)) {
            $this->valueNumber = number_format($value, 4, '.', '');
        } elseif (\is_string($value)) {
            $this->valueText = self::indexedText($value);
            if (preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}(:\d{2})?)?/', $value) === 1) {
                // Indexed in UTC, as every moment is kept and compared: one with its zone is that moment, a day
                // or a time without a zone (a date field's) is read as UTC's, as the queries read theirs.
                try {
                    $utc = new \DateTimeZone('UTC');
                    $this->valueDate = new \DateTimeImmutable($value, $utc)->setTimezone($utc);
                } catch (\Exception) {
                    // Looked like a date, was not one: text it stays.
                }
            } elseif (is_numeric($value)) {
                $this->valueNumber = number_format((float) $value, 4, '.', '');
            }
        }
    }

    /** Keeps a value of an add-on's object, as its queries compare it. */
    public function index(mixed $value): void
    {
        if (\is_array($value) && \is_string($value['$ref'] ?? null) && \is_int($value['id'] ?? null)) {
            $this->setReference($value['$ref'], $value['id']);
        } elseif (\is_array($value) && isset($value[self::MONEY]) && is_numeric($value[self::MONEY])) {
            $this->set((float) $value[self::MONEY]);
        } else {
            $this->set(\is_array($value) ? (string) json_encode($value) : $value);
        }
    }

    /**
     * An indexed reference: the id as a number, its kind beside it as text (`ref:customer`), so the records that name
     * a customer in any of their fields are found on erasure.
     */
    private function setReference(string $kind, int $id): void
    {
        $this->value = ['v' => $id];
        $this->valueText = self::REFERENCE . $kind;
        $this->valueNumber = number_format($id, 4, '.', '');
        $this->valueDate = null;
    }

    /** What a reference's kind is indexed as. */
    public const string REFERENCE = 'ref:';

    /**
     * Text as its column holds it: as it is when it fits, else its beginning and a digest of the whole, so equality
     * on a long text is equality of the whole text, not of its first characters; order goes by the beginning.
     */
    public static function indexedText(string $text): string
    {
        if (mb_strlen($text) <= self::MAX_TEXT) {
            return $text;
        }

        return mb_substr($text, 0, self::MAX_TEXT - 41) . '#' . sha1($text);
    }

    public function field(): string
    {
        return $this->field;
    }

    public function recordId(): int
    {
        return $this->recordId;
    }

    public function value(): mixed
    {
        return $this->value['v'] ?? null;
    }
}
