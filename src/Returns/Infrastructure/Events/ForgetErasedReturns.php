<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Infrastructure\Events;

use OrillaCart\Ordering\Domain\Event\OrderAnonymised;
use OrillaCart\Returns\Domain\ReturnRepository;
use OrillaCart\Shared\Persistence\Transactions;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * A return keeps the items, the reason and the money of an order whose customer was erased, not the words written
 * with it: the customer's comment and the shop's answer to them.
 */
final readonly class ForgetErasedReturns
{
    public function __construct(private ReturnRepository $returns, private Transactions $transactions) {}

    #[AsEventListener]
    public function anonymised(OrderAnonymised $event): void
    {
        // In a transaction, the returns locked at their first read (PLAN 1127): written outside one before.
        $this->transactions->run(function () use ($event): void {
            foreach ($this->returns->forOrder($event->orderId, true) as $return) {
                if ($return->comment() !== '' || $return->answer() !== '') {
                    $return->forgetWords();
                    $this->returns->save($return);
                }
            }
        });
    }
}
