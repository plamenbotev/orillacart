<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application\Dto;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Checkout\Application\OrderPricing;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\Ordering\Application\Dto\OrderFieldView;
use OrillaCart\Shipping\Application\Dto\DeliveryPick;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Tax\Application\Dto\ReverseCharge;

/**
 * An order checkout checked and may place: the cart it is placed from, priced as the shopper saw it, with where it
 * goes, how it is paid and the answers to the checkout's questions.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class CheckedOrder
{
    /**
     * @param Priced                                               $priced
     * @param AddressData|null                                     $shipping    where it is shipped; null for an order
     *                                                                          nothing in needs shipping
     * @param string|null                                          $gateway     how the rest is paid; null for an order
     *                                                                          gift cards pay whole, or that costs
     *                                                                          nothing
     * @param list<OrderFieldView>                                 $answers
     * @param array<string, array{label: string, answer: string}> $shopAnswers the answers in the shop's own language
     * @param list<string>                                         $addressNotes what the address checks noted
     */
    public function __construct(
        public CartContents $contents,
        public array $priced,
        public AddressData $billing,
        public ?AddressData $shipping,
        public ReverseCharge $reverse,
        public string $currency,
        public ?PickupPointView $pickupPoint,
        public ?DeliveryPick $delivery,
        public GiftCardPlan $plan,
        public ?string $gateway,
        public array $answers,
        public array $shopAnswers,
        public array $addressNotes,
    ) {}

    /** @return list<int> the files in it sold as downloads, by id */
    public function downloads(): array
    {
        return ItemQuote::downloadsOf(array_column($this->priced['lines'], 'quote'));
    }
}
