<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

/**
 * A cart's lines as its order writes them: what a coupon made free of the shopper's own items stands apart, as
 * given by it (GivenItems::ownAsGiven()).
 */
final readonly class WrittenLines
{
    /**
     * @param list<array{product_id: int, option_ids: list<int>, bundle_choices?: list<int>, quantity: int, unit_price?: ?string, given?: ?string, own?: bool, add_on?: array{type: string, label: string}|null, extra?: string, personalisation?: list<array{id: string, label: string, answer: string, value: string, price: ?string, upload_id: ?int}>}> $lines
     */
    public function __construct(public array $lines) {}
}
