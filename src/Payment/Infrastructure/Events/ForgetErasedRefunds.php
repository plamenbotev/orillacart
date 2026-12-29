<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Infrastructure\Events;

use OrillaCart\Ordering\Domain\Event\OrderAnonymised;
use OrillaCart\Payment\Domain\RefundRepository;
use OrillaCart\Shared\Persistence\Transactions;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * The refunds of an order whose customer was erased keep the money and the items, not the words written with them.
 */
final readonly class ForgetErasedRefunds
{
    public function __construct(private RefundRepository $refunds, private Transactions $transactions) {}

    #[AsEventListener]
    public function anonymised(OrderAnonymised $event): void
    {
        $this->transactions->run(function () use ($event): void {
            foreach ($this->refunds->ofOrder($event->orderId, true) as $refund) {
                $refund->forgetWords();
                $this->refunds->save($refund);
            }
        });
    }
}
