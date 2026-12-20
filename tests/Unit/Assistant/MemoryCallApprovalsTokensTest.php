<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Assistant;

use OrillaCart\Assistant\Application\Dto\ApprovalRequest;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Tests\Fixtures\Assistant\MemoryCallApprovals;
use PHPUnit\Framework\TestCase;

/**
 * The tests' approvals give every approval a token of its own, as the site's do (PLAN 1160): one counted from how
 * many were waiting took the token of one still waiting once another was spent, and replaced it.
 */
final class MemoryCallApprovalsTokensTest extends TestCase
{
    public function testAnApprovalAskedAfterOneWasSpentHasATokenOfItsOwn(): void
    {
        $approvals = new MemoryCallApprovals();
        $caller = new Caller(1, null, false);
        $first = $approvals->ask($caller, new ApprovalRequest('first', 'Refund order', 'Money moves.', 'Gives 5.00 back.'), 60);
        $second = $approvals->ask($caller, new ApprovalRequest('second', 'Refund order', 'Money moves.', 'Gives 6.00 back.'), 60);
        $approvals->spend($first);

        $third = $approvals->ask($caller, new ApprovalRequest('third', 'Refund order', 'Money moves.', 'Gives 7.00 back.'), 60);

        self::assertNotSame($second->token, $third->token);
        self::assertSame('second', $approvals->byToken($second->token)?->call, 'the one still waiting is kept');
    }
}
