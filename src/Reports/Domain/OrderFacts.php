<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Domain;

use OrillaCart\Shared\Domain\Contract;

/**
 * Everything the reports keep of one order: written together, replacing what was kept before.
 */
final readonly class OrderFacts
{
    /**
     * @param list<SoldLine>    $lines
     * @param list<UsedCoupon>  $coupons
     * @param list<GivenRefund> $refunds
     * @param list<CollectedTax>  $taxes
     */
    public function __construct(
        public SoldOrder $order,
        public array $lines = [],
        public array $coupons = [],
        public array $refunds = [],
        public array $taxes = [],
    ) {}

    /**
     * A batch names every order it has facts of: an order's facts written without its old ones forgotten would be
     * kept twice, or refused by its key halfway through the batch.
     *
     * @param list<int>  $orderIds the orders the batch covers
     * @param list<self> $facts
     */
    public static function coveredBy(array $orderIds, array $facts): void
    {
        $named = array_flip($orderIds);
        foreach ($facts as $fact) {
            Contract::holds(isset($named[$fact->order->orderId]), \sprintf('The facts of order %d are written in a batch that does not name it.', $fact->order->orderId));
        }
    }
}
