<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\Money;

/**
 * What can be added across days. Keep the splits the overview offers and the first-order mark for the
 * customer chart. A customer who bought on two days still counts once for the period, never once per day.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'report_daily_sales')]
class DailySales
{
    /** A day can hold the sum of many amounts at the currency's full precision. */
    private const int PRECISION = Money::PRECISION + 10;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 3)]
        public readonly string $currency,
        #[ORM\Id]
        #[ORM\Column(type: 'date_immutable')]
        public readonly \DateTimeImmutable $day,
        #[ORM\Id]
        #[ORM\Column]
        public readonly bool $firstPaid,
        #[ORM\Id]
        #[ORM\Column(length: 64)]
        public readonly string $splitKey,
        #[ORM\Column(length: 100)]
        public readonly string $payment,
        #[ORM\Column(length: 2)]
        public readonly string $country,
        #[ORM\Column(length: 255)]
        public readonly string $shipping,
        #[ORM\Column(length: 100)]
        public readonly string $source,
        #[ORM\Column]
        public readonly int $orders,
        #[ORM\Column(type: 'bigint')]
        public readonly int $items,
        #[ORM\Column(type: 'decimal', precision: self::PRECISION, scale: Money::DECIMALS)]
        public readonly string $gross,
        #[ORM\Column(type: 'decimal', precision: self::PRECISION, scale: Money::DECIMALS)]
        public readonly string $discount,
        #[ORM\Column(type: 'decimal', precision: self::PRECISION, scale: Money::DECIMALS)]
        public readonly string $shippingTotal,
        #[ORM\Column(type: 'decimal', precision: self::PRECISION, scale: Money::DECIMALS)]
        public readonly string $tax,
        #[ORM\Column(type: 'decimal', precision: self::PRECISION, scale: Money::DECIMALS)]
        public readonly string $total,
    ) {}
}
