<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Assistant;

use OrillaCart\Assistant\Application\CallApprovals;
use OrillaCart\Assistant\Application\Dto\ApprovalRequest;
use OrillaCart\Assistant\Application\Dto\CallApproval;
use OrillaCart\Assistant\Application\Dto\Caller;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * The approval page in memory: a test answers for the owner. As the site's, a call is found by the latest approval
 * asked for it, and an approval lasts its time by the shop's clock.
 */
final class MemoryCallApprovals implements CallApprovals
{
    public function __construct(private readonly ClockInterface $clock = new NativeClock()) {}

    /** @var array<string, CallApproval> by token */
    public array $approvals = [];

    /** @var list<string> tokens another request spends at the same moment, before this one can */
    public array $raced = [];

    /** How many were asked for: each its own token, never one of another, even of one spent. */
    private int $asked = 0;

    public function find(Caller $caller, string $call): ?CallApproval
    {
        foreach (array_reverse($this->approvals) as $approval) {
            if ($approval->userId === $caller->userId && $approval->keyId === $caller->keyId && $approval->call === $call) {
                return $this->byToken($approval->token);
            }
        }

        return null;
    }

    public function byToken(string $token): ?CallApproval
    {
        $approval = $this->approvals[$token] ?? null;

        return $approval !== null && $approval->expiresAt >= $this->clock->now()->getTimestamp() ? $approval : null;
    }

    public function ask(Caller $caller, ApprovalRequest $request, int $seconds): CallApproval
    {
        $token = str_pad((string) ++$this->asked, 32, '0', STR_PAD_LEFT);

        return $this->approvals[$token] = new CallApproval($token, $caller->userId, $caller->keyId, $request->call, $request->title, $request->risk, $request->what, CallApproval::WAITING, $this->clock->now()->getTimestamp() + $seconds, $request->tool, $request->allowFor);
    }

    public function answer(CallApproval $approval, bool $yes, ?int $allowedUntil = null): void
    {
        $this->approvals[$approval->token] = $approval->answered($yes, $allowedUntil);
    }

    public function spend(CallApproval $approval): bool
    {
        $spent = isset($this->approvals[$approval->token]) && !\in_array($approval->token, $this->raced, true);
        unset($this->approvals[$approval->token]);

        return $spent;
    }

    public function url(CallApproval $approval): string
    {
        return "https://shop.test/wp-admin/admin.php?page=orillacart-approve&request={$approval->token}";
    }

    /** The owner answers the one waiting approval. */
    public function answerWaiting(bool $yes): void
    {
        foreach ($this->approvals as $approval) {
            if ($approval->state === CallApproval::WAITING) {
                $this->answer($approval, $yes);
            }
        }
    }
}
