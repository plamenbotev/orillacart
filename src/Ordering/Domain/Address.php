<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Geography\Domain\AddressFormat;

/**
 * A postal address as the customer gave it at checkout. Orders keep it unchanged. Where an order has none, as
 * one that ships nothing, its columns hold empty strings: every column but the state holds text.
 */
#[ORM\Embeddable]
final class Address
{
    public const int MAX_LENGTH = AddressFormat::MAX_PART_LENGTH;

    #[ORM\Column(length: self::MAX_LENGTH, options: ['default' => ''])]
    private string $firstName;

    #[ORM\Column(length: self::MAX_LENGTH, options: ['default' => ''])]
    private string $lastName;

    #[ORM\Column(length: self::MAX_LENGTH, options: ['default' => ''])]
    private string $street;

    #[ORM\Column(length: self::MAX_LENGTH, options: ['default' => ''])]
    private string $city;

    #[ORM\Column(length: 20, options: ['default' => ''])]
    private string $postcode;

    #[ORM\Column(length: 2, options: ['default' => ''])]
    private string $country;

    #[ORM\Column(length: 3, nullable: true)]
    private ?string $state;

    #[ORM\Column(length: 40, options: ['default' => ''])]
    private string $phone;

    /**
     * An address made whole, trimmed and checked.
     *
     * @throws OrderRuleViolation for a missing name, street or city, or a malformed country or state code
     */
    public function __construct(string $firstName, string $lastName, string $street, string $city, string $postcode, string $country, ?string $state, string $phone)
    {
        foreach (['first name' => $firstName, 'last name' => $lastName, 'street' => $street, 'city' => $city] as $name => $value) {
            if (trim($value) === '' || mb_strlen(trim($value)) > self::MAX_LENGTH) {
                throw new OrderRuleViolation('An address needs a %1$s of up to %2$d characters.', 'orillacart_invalid_address', values: [$name, self::MAX_LENGTH]);
            }
        }
        if (preg_match('/^[A-Z]{2}$/D', $country) !== 1 || ($state !== null && preg_match('/^[A-Z0-9]{1,3}$/D', $state) !== 1)) {
            throw new OrderRuleViolation('An address needs a known country and, where the country has them, a state.', 'orillacart_invalid_address');
        }

        $this->firstName = trim($firstName);
        $this->lastName = trim($lastName);
        $this->street = trim($street);
        $this->city = trim($city);
        $this->postcode = mb_substr(trim($postcode), 0, 20);
        $this->country = $country;
        $this->state = $state;
        $this->phone = mb_substr(trim($phone), 0, 40);
    }

    /**
     * This address with the person gone, as a privacy request asks: the country and state stay, since the books
     * need them for the tax charged.
     */
    public function anonymised(): self
    {
        return self::unchecked('Anonymised', $this->country, $this->state);
    }

    /** No address: the columns an order that ships nothing leaves empty. */
    public static function none(): self
    {
        return self::unchecked('', '', null);
    }

    /** An address no person can be reached at, which the checks of a given one would refuse. */
    private static function unchecked(string $firstName, string $country, ?string $state): self
    {
        $address = new \ReflectionClass(self::class)->newInstanceWithoutConstructor();
        $address->firstName = $firstName;
        $address->lastName = '';
        $address->street = '';
        $address->city = '';
        $address->postcode = '';
        $address->country = $country;
        $address->state = $state;
        $address->phone = '';

        return $address;
    }

    public function firstName(): string
    {
        return $this->firstName;
    }

    public function lastName(): string
    {
        return $this->lastName;
    }

    public function street(): string
    {
        return $this->street;
    }

    public function city(): string
    {
        return $this->city;
    }

    public function postcode(): string
    {
        return $this->postcode;
    }

    public function country(): string
    {
        return $this->country;
    }

    public function state(): ?string
    {
        return $this->state;
    }

    public function phone(): string
    {
        return $this->phone;
    }

    /** Whether this is none(): an order that ships nothing has no shipping address. */
    public function isEmpty(): bool
    {
        return $this->country === '';
    }

    /** Whether it is the same place, whatever the phone: a parcel goes to the same door. */
    public function samePlaceAs(self $other): bool
    {
        return [$this->firstName, $this->lastName, $this->street, $this->city, $this->postcode, $this->country, $this->state]
            === [$other->firstName, $other->lastName, $other->street, $other->city, $other->postcode, $other->country, $other->state];
    }
}
