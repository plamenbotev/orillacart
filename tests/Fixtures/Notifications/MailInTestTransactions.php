<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;

/**
 * The fake side of a contract about mail (PLAN 1160): the test's transactions, which the fake is given, so what it
 * sends inside one is kept with it; nothing waits for a worker.
 */
trait MailInTestTransactions
{
    private ?ImmediateTransactions $mailTransactions = null;

    /** The transactions the fake is given. */
    private function mailTransactions(): ImmediateTransactions
    {
        return $this->mailTransactions ??= new ImmediateTransactions();
    }

    protected function inTransaction(\Closure $work): void
    {
        $this->mailTransactions()->run($work);
    }

    protected function sendQueued(): void {}
}
