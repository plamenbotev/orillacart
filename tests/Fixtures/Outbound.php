<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

use OrillaCart\Shared\Domain\Contract;

/**
 * The fakes of what the shop asks outside itself (a payment provider, a courier, a VAT register, a mailing list)
 * keep the rule the real requests keep (design 79, PLAN 1073): nothing is asked while a transaction is open. The
 * answer would be recorded with data a rollback takes back, and the transaction's locks wait on another server.
 */
final class Outbound
{
    public static function asked(string $what): void
    {
        Contract::holds(!ImmediateTransactions::anyOpen(), \sprintf('%s was asked inside a transaction: ask before the transaction that records the answer, or after it.', $what));
    }
}
