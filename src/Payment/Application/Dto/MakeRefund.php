<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Ordering\Application\Dto\RefundOrder;
use OrillaCart\Ordering\Domain\OrderNote;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Command: give money back for an order, through the gateway that took the payment when it can, or record a
 * refund the shop made outside, such as a bank transfer back.
 */
final readonly class MakeRefund
{
    /**
     * @param string|null      $amount  how much goes back; left out, what the items and shipping named are worth with
     *                                  their charges (ItemRefunds asks the returns' owner)
     * @param list<RefundLine> $lines   the items it covers, if any
     * @param bool             $outside the shop gave the money back itself; the gateway is not asked
     * @param bool             $storeCredit the money goes back as store credit (a gift card for a guest); the
     *                                      gateway is not asked
     */
    public function __construct(
        #[Assert\Regex('/^\d{1,11}(\.\d{1,4})?$/', message: 'Use an amount with up to four decimals, such as 19.90.')]
        public ?string $amount = null,
        #[Assert\Valid]
        #[Assert\Count(max: 500)]
        public array $lines = [],
        public bool $shipping = false,
        public bool $restock = false,
        #[Assert\Length(max: OrderNote::MAX_LENGTH)]
        public string $reason = '',
        public bool $outside = false,
        public bool $storeCredit = false,
    ) {}

    public function forOrder(): RefundOrder
    {
        return new RefundOrder($this->amount ?? throw new \LogicException('A refund of no amount was not worked out first (ItemRefunds).'), $this->lines, $this->shipping, $this->restock, $this->reason);
    }
}
