<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\Money;

/**
 * How the shop set up one payment gateway: whether checkout offers it, under which name, in which countries,
 * what the customer reads before and after ordering, the fee an order paid this way pays, and the gateway's own
 * settings (such as PayPal's keys).
 */
#[ORM\Entity]
#[ORM\Table(name: 'payment_methods')]
#[ORM\UniqueConstraint(name: 'payment_method_gateway', columns: ['gateway'])]
class PaymentMethod
{
    public const int MAX_NAME_LENGTH = 100;
    public const int MAX_TEXT_LENGTH = 5000;

    /** Counted up by every save: a save of a copy changed meanwhile by someone else is refused (design 79). */
    #[ORM\Version]
    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 40)]
    private string $gateway;

    #[ORM\Column(length: self::MAX_NAME_LENGTH)]
    private string $name;

    #[ORM\Column]
    private bool $active;

    #[ORM\Column]
    private int $position;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $countries;

    #[ORM\Column(type: 'text')]
    private string $instructions;

    #[ORM\Column(type: 'text')]
    private string $receiptNote;

    /** @var array<string, string|bool> */
    #[ORM\Column(type: 'sealed_json')]
    private array $settings;

    /** Whose the settings are (Extension\SettingsHolder); empty for a gateway that needs not say. */
    #[ORM\Column(length: 120, options: ['default' => ''])]
    private string $settingsHolder = '';

    /** A fee for paying this way, as the shop's prices are (before tax, or including it). */
    #[ORM\Column(type: 'decimal', precision: Money::PRECISION, scale: Money::DECIMALS, options: ['default' => '0.0000'])]
    private string $fee = '0';

    /** And a percentage of the items (less discounts) and shipping. */
    #[ORM\Column(type: 'decimal', precision: 7, scale: 4, options: ['default' => '0.0000'])]
    private string $feePercent = '0';

    /** What the totals call the fee; empty for the method's name. */
    #[ORM\Column(length: self::MAX_NAME_LENGTH, options: ['default' => ''])]
    private string $feeLabel = '';

    /**
     * @param list<string>               $countries ISO 3166-1 codes where checkout offers it; empty for everywhere
     * @param array<string, string|bool> $settings  the gateway's own settings, checked by the gateway
     */
    public function __construct(string $gateway, string $name, bool $active = false, int $position = 0, array $countries = [], string $instructions = '', string $receiptNote = '', array $settings = [])
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $gateway) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a gateway id.', $gateway));
        }
        $this->gateway = $gateway;
        $this->change($name, $active, $position, $countries, new PaymentMethodTexts($instructions, $receiptNote), $settings);
    }

    /**
     * @param list<string>               $countries
     * @param array<string, string|bool> $settings
     */
    public function change(string $name, bool $active, int $position, array $countries, PaymentMethodTexts $texts, array $settings): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new PaymentRuleViolation('A payment method needs a name of up to %d characters.', 'orillacart_invalid_payment_method_name', values: [self::MAX_NAME_LENGTH]);
        }
        foreach ($countries as $country) {
            if (preg_match('/^[A-Z]{2}$/D', $country) !== 1) {
                throw new PaymentRuleViolation('"%s" is not a country code.', 'orillacart_invalid_country', values: [$country]);
            }
        }
        $this->name = $name;
        $this->active = $active;
        $this->position = $position;
        $this->countries = array_values(array_unique($countries));
        $this->instructions = $texts->instructions;
        $this->receiptNote = $texts->receiptNote;
        $this->settings = $settings;
    }

    /** Where checkout shows it among the others, lowest first. */
    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    /** The settings are of this one from now on. */
    public function holdSettingsFor(string $holder): void
    {
        $this->settingsHolder = $holder;
    }

    public function settingsHolder(): string
    {
        return $this->settingsHolder;
    }

    /** What the settings were for is gone, or is another's now: they go, and the method is off until it is set up again. */
    public function forgetSettings(): void
    {
        $this->settings = [];
        $this->active = false;
    }

    /** Null until the shop first saves it. */
    public function id(): ?int
    {
        return $this->id;
    }

    public function gateway(): string
    {
        return $this->gateway;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function position(): int
    {
        return $this->position;
    }

    /** @return list<string> */
    public function countries(): array
    {
        return $this->countries;
    }

    public function instructions(): string
    {
        return $this->instructions;
    }

    public function receiptNote(): string
    {
        return $this->receiptNote;
    }

    /** @return array<string, string|bool> */
    public function settings(): array
    {
        return $this->settings;
    }

    /**
     * @param string $percent of the items, less discounts, and shipping: "2.5"
     *
     * @throws PaymentRuleViolation for a fee below zero, a percentage not from 0 to 100, or a label too long
     */
    public function chargeFee(Money $fixed, string $percent, string $label): void
    {
        if ($fixed->isNegative()) {
            throw new PaymentRuleViolation('A fee cannot be less than nothing.', 'orillacart_invalid_payment_fee');
        }
        if (preg_match('/^\d{1,3}(\.\d{1,4})?$/D', $percent) !== 1 || (float) $percent > 100) {
            throw new PaymentRuleViolation('A fee\'s percentage is from 0 to 100, with up to four decimals.', 'orillacart_invalid_payment_fee');
        }
        $label = trim($label);
        if (mb_strlen($label) > self::MAX_NAME_LENGTH) {
            throw new PaymentRuleViolation('A fee\'s label has up to %d characters.', 'orillacart_invalid_payment_fee', values: [self::MAX_NAME_LENGTH]);
        }
        $this->fee = $fixed->toFixed();
        $this->feePercent = Money::of($percent)->toFixed();
        $this->feeLabel = $label;
    }

    public function fee(): Money
    {
        return Money::of($this->fee);
    }

    public function feePercent(): string
    {
        return (string) Money::of($this->feePercent);
    }

    /** What the totals call the fee. */
    public function feeLabel(): string
    {
        return $this->feeLabel === '' ? $this->name : $this->feeLabel;
    }

    /** Whether the fee has a label of its own rather than the method's name. */
    public function hasFeeLabel(): bool
    {
        return $this->feeLabel !== '';
    }

    /** Whether a customer billed in this country may use it; without a country, only methods for everywhere. */
    public function servesCountry(?string $country): bool
    {
        return $this->countries === [] || ($country !== null && \in_array($country, $this->countries, true));
    }
}
