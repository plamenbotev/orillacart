<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\PostcodePattern;

/**
 * One way a carrier ships: where to, which parcels, and the price. Checkout offers it when the parcel's
 * destination is in one of its regions and matches one of its postcodes but none it excludes, it carries the shipping class of every item, and every measure of the parcel
 * (its count of items too) is in its range.
 */
#[ORM\Entity]
#[ORM\Table(name: 'shipping_rates')]
class ShippingRate
{
    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: RateDetails::MAX_NAME_LENGTH)]
    private string $name;

    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS)]
    private string $price;

    #[ORM\Column]
    private bool $perItem;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $regions;

    #[ORM\Embedded(columnPrefix: 'weight_')]
    private Range $weight;

    #[ORM\Embedded(columnPrefix: 'volume_')]
    private Range $volume;

    #[ORM\Embedded(columnPrefix: 'length_')]
    private Range $length;

    #[ORM\Embedded(columnPrefix: 'width_')]
    private Range $width;

    #[ORM\Embedded(columnPrefix: 'height_')]
    private Range $height;

    #[ORM\Embedded(columnPrefix: 'subtotal_')]
    private Range $subtotal;

    #[ORM\Embedded(columnPrefix: 'items_')]
    private Range $items;

    #[ORM\Column]
    private bool $taxable;

    #[ORM\Column(nullable: true)]
    private ?int $taxGroupId;

    /** @var list<int> */
    #[ORM\Column(type: 'json')]
    private array $classes = [];

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $postcodes = [];

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $excludedRegions = [];

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $excludedPostcodes = [];

    /**
     * Created through Carrier::replaceRates().
     */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: Carrier::class, inversedBy: 'rates')]
        #[ORM\JoinColumn(name: 'carrier_id', nullable: false, onDelete: 'CASCADE')]
        private Carrier $carrier,
        RateDetails $details,
        #[ORM\Column]
        private int $position,
    ) {
        $this->change($details, $position);
    }

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The shipping rate has no id until it is saved.');
    }

    public function isSaved(): bool
    {
        return $this->id !== null;
    }

    public function carrier(): Carrier
    {
        return $this->carrier;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function change(RateDetails $details, int $position): void
    {
        $this->name = trim($details->name);
        $this->price = $details->price->toFixed();
        $this->perItem = $details->perItem;
        $this->regions = array_values(array_map(static fn(Region $region): string => (string) $region, $details->regions));
        $this->weight = $details->weight;
        $this->volume = $details->volume;
        $this->length = $details->length;
        $this->width = $details->width;
        $this->height = $details->height;
        $this->subtotal = $details->subtotal;
        $this->items = $details->items;
        $this->taxable = $details->taxable;
        $this->taxGroupId = $details->taxGroupId;
        $this->classes = array_values($details->classes);
        $this->postcodes = array_values(array_map(strval(...), $details->postcodes));
        $this->excludedRegions = array_values(array_map(strval(...), $details->excludedRegions));
        $this->excludedPostcodes = array_values(array_map(strval(...), $details->excludedPostcodes));
        $this->position = $position;
    }

    public function details(): RateDetails
    {
        return new RateDetails(
            $this->name,
            Money::of($this->price),
            $this->perItem,
            array_map(Region::of(...), $this->regions),
            $this->weight,
            $this->volume,
            $this->length,
            $this->width,
            $this->height,
            $this->subtotal,
            $this->taxable,
            $this->taxGroupId,
            $this->classes,
            array_map(PostcodePattern::of(...), $this->postcodes),
            array_map(Region::of(...), $this->excludedRegions),
            array_map(PostcodePattern::of(...), $this->excludedPostcodes),
            $this->items,
        );
    }

    public function name(): string
    {
        return $this->name;
    }

    /**
     * Whether the rate takes this parcel to this destination. Without a destination, only rates that ship
     * everywhere can be offered.
     */
    public function accepts(?Destination $destination, Parcel $parcel): bool
    {
        $regions = array_map(Region::of(...), $this->regions);
        if ($regions !== []) {
            $reached = false;
            foreach ($regions as $region) {
                $reached = $reached || ($destination !== null && $region->contains($destination));
            }
            if (!$reached) {
                return false;
            }
        }

        foreach ($this->excludedRegions as $excluded) {
            if ($destination !== null && Region::of($excluded)->contains($destination)) {
                return false;
            }
        }
        $postcode = $destination?->postcode;
        foreach ($this->excludedPostcodes as $excluded) {
            if ($postcode !== null && $postcode !== '' && PostcodePattern::of($excluded)->matches($postcode)) {
                return false;
            }
        }
        if ($this->postcodes !== []) {
            if ($postcode === null || $postcode === '' || array_filter($this->postcodes, static fn(string $pattern): bool => PostcodePattern::of($pattern)->matches($postcode)) === []) {
                return false;
            }
        }
        if ($this->classes !== [] && array_diff($parcel->classes, $this->classes) !== []) {
            return false;
        }
        // Carrying every item, it leaves goods to the rates made for their class, when the carrier says so.
        if ($this->classes === [] && $this->carrier->keepsClassesToTheirRates() && array_intersect($parcel->classes, $this->carrier->namedClasses()) !== []) {
            return false;
        }

        return $this->weight->contains($parcel->weight)
            && $this->volume->contains($parcel->volume)
            && $this->length->contains($parcel->length)
            && $this->width->contains($parcel->width)
            && $this->height->contains($parcel->height)
            && $this->items->contains(Measure::of((string) $parcel->items))
            && $this->subtotal->contains(Measure::of((string) $parcel->subtotal->atLeastZero()));
    }

    /** The price before tax for this parcel. */
    public function priceFor(Parcel $parcel): Money
    {
        $price = Money::of($this->price);

        return $this->perItem ? $price->times($parcel->items) : $price;
    }

    /** The shop measures in other units now: the ranges in them, volumes by the cube of a side's factor. */
    public function measuredIn(float $weightFactor, float $lengthFactor): void
    {
        $this->weight = $this->weight->scaled($weightFactor);
        $this->volume = $this->volume->scaled($lengthFactor ** 3);
        $this->length = $this->length->scaled($lengthFactor);
        $this->width = $this->width->scaled($lengthFactor);
        $this->height = $this->height->scaled($lengthFactor);
    }
}
