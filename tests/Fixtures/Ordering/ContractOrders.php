<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Ordering;

use OrillaCart\Ordering\Domain\Address;
use OrillaCart\Ordering\Domain\LineDownload;
use OrillaCart\Ordering\Domain\LineDraft;
use OrillaCart\Ordering\Domain\LineType;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderDraft;
use OrillaCart\Ordering\Domain\ShippingChoice;
use OrillaCart\Shared\Domain\Money;

/**
 * Orders of one item for the orders' contracts (PLAN 1160), each named by a run's own tag so the real side, which
 * shares its tables with the site's other orders, finds only the contract's: "<who>.<tag>@example.com".
 */
final class ContractOrders
{
    /**
     * @param list<LineDownload> $downloads the files the item grants once paid
     */
    public static function one(
        string $tag,
        string $who,
        string $total,
        ?int $customer = null,
        ?string $gateway = 'cod',
        ?\DateTimeImmutable $placedAt = null,
        bool $ships = false,
        int $product = 2_100_000_000,
        array $downloads = [],
        ?int $downloadLimit = null,
    ): Order {
        $amount = Money::of($total);
        $address = new Address('Ann', "Tester {$tag}", '1 Main Street', 'Sofia', '1000', 'BG', null, '+359 2 000 000');
        $lines = [new LineDraft($product, null, [], [], "Lamp {$tag}", null, 1, $amount, $amount, [], $ships, downloads: $downloads, downloadLimit: $downloadLimit)];
        $shipping = null;
        if ($ships) {
            $lines[] = new LineDraft(null, null, [], [], 'Shipping', null, 1, Money::zero(), Money::zero(), [], true, type: LineType::Shipping);
            $shipping = new ShippingChoice('rate:1', "Carrier {$tag}", 'Express');
        }

        return new Order(new OrderDraft(
            $customer,
            "{$who}.{$tag}@example.com",
            $address,
            $ships ? $address : null,
            $lines,
            $shipping,
            $amount,
            'EUR',
            $gateway,
            'Cash',
            '',
            '',
            $placedAt ?? new \DateTimeImmutable('2030-01-01 10:00', new \DateTimeZone('UTC')),
        ));
    }
}
