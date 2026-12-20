<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Assistant;

use OrillaCart\Assistant\Application\CallApprovals;
use OrillaCart\Assistant\Application\Dto\ApprovalRequest;
use OrillaCart\Assistant\Application\Dto\CallApproval;
use OrillaCart\Assistant\Application\Dto\Caller;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What every keeper of the owner's approvals does, the site's and the tests' alike (PLAN 1160): an approval asked
 * for has a token of its own and waits, found by its token and by its caller's call (the latest asked), never by
 * another caller's; the owner's answer is kept with it; it lasts its time by the shop's clock; and it is spent
 * once, then found no more.
 */
abstract class CallApprovalsContract extends TestCase
{
    /** The shop's clock: now. */
    protected MockClock $clock;

    /** @var list<CallApproval> the approvals the test asked for */
    protected array $asked = [];

    abstract protected function approvals(): CallApprovals;

    protected function setUp(): void
    {
        $this->clock = new MockClock();
    }

    public function testAnApprovalWaitsFoundByItsTokenAndItsCallersCall(): void
    {
        $approvals = $this->approvals();
        $caller = new Caller(1160, 7, false);
        $approval = $this->ask($caller, 'call-a', 300);
        $other = $this->ask($caller, 'call-b', 300);

        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $approval->token);
        self::assertNotSame($approval->token, $other->token, 'a token of its own');
        self::assertSame([CallApproval::WAITING, $this->clock->now()->getTimestamp() + 300], [$approval->state, $approval->expiresAt]);
        $found = $approvals->byToken($approval->token) ?? self::fail('asked');
        self::assertSame([1160, 7, 'call-a', 'Refund order', 'Money moves.', 'Gives 5.00 back.', 'refund', 30, CallApproval::WAITING], [$found->userId, $found->keyId, $found->call, $found->title, $found->risk, $found->what, $found->tool, $found->allowFor, $found->state]);
        self::assertSame($approval->token, $approvals->find($caller, 'call-a')?->token);
        self::assertNull($approvals->find(new Caller(1160, 8, false), 'call-a'), 'another key\'s');
        self::assertNull($approvals->find(new Caller(1160, null, false), 'call-a'), 'the user\'s own, with no key');
        self::assertNull($approvals->find(new Caller(1161, 7, false), 'call-a'), 'another user\'s');
        self::assertNull($approvals->find($caller, 'call-c'));
        self::assertNull($approvals->byToken(str_repeat('0', 32)));
        self::assertNull($approvals->byToken('not a token'));

        $again = $this->ask($caller, 'call-a', 300);
        self::assertSame($again->token, $this->approvals()->find($caller, 'call-a')?->token, 'the latest asked for the call');

        parse_str((string) parse_url($approvals->url($approval), \PHP_URL_QUERY), $query);
        self::assertSame(['orillacart-approve', $approval->token], [$query['page'] ?? null, $query['request'] ?? null], 'the approval page, with its token');
    }

    public function testTheOwnersAnswerIsKeptAndTheApprovalIsSpentOnce(): void
    {
        $approvals = $this->approvals();
        $caller = new Caller(1160, null, false);
        $approval = $this->ask($caller, 'call-a', 300);
        $until = $this->clock->now()->getTimestamp() + 1800;

        $approvals->answer($approval, true, $until);
        $found = $approvals->find($caller, 'call-a') ?? self::fail('answered');
        self::assertSame([CallApproval::APPROVED, $until], [$found->state, $found->allowedUntil]);
        $refused = $this->ask($caller, 'call-b', 300);
        $approvals->answer($refused, false, $until);
        self::assertSame([CallApproval::REFUSED, null], [$approvals->byToken($refused->token)?->state, $approvals->byToken($refused->token)?->allowedUntil], 'a no lets nothing run unasked');

        self::assertTrue($approvals->spend($found));
        self::assertFalse($approvals->spend($found), 'once');
        self::assertNull($approvals->find($caller, 'call-a'));
        self::assertNull($approvals->byToken($approval->token));
    }

    public function testAnApprovalLastsItsTimeByTheShopsClock(): void
    {
        $approvals = $this->approvals();
        $caller = new Caller(1160, 7, false);
        $approval = $this->ask($caller, 'call-a', 300);

        $this->clock->modify('+300 seconds');
        self::assertSame($approval->token, $approvals->find($caller, 'call-a')?->token, 'to its last second');
        $this->clock->modify('+1 second');
        self::assertNull($approvals->find($caller, 'call-a'), 'not after');
        self::assertNull($approvals->byToken($approval->token));
    }

    private function ask(Caller $caller, string $call, int $seconds): CallApproval
    {
        return $this->asked[] = $this->approvals()->ask($caller, new ApprovalRequest($call, 'Refund order', 'Money moves.', 'Gives 5.00 back.', 'refund', 30), $seconds);
    }
}
