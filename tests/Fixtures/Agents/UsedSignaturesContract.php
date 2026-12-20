<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Agents;

use OrillaCart\Agents\Application\UsedSignatures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What every keeper of taken signatures does, the database's and the tests' alike: a signature is taken once while
 * it holds, and forgotten once it would have expired anyway; and never inside one of the shop's transactions, whose
 * rollback would give it back while what it guarded may have happened (PLAN 1194).
 */
abstract class UsedSignaturesContract extends TestCase
{
    protected MockClock $clock;

    abstract protected function signatures(): UsedSignatures;

    /** Runs the work in one of the shop's transactions, the transactions the store is given. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testASignatureIsTakenOnceUntilItWouldExpire(): void
    {
        $signatures = $this->signatures();
        $bytes = random_bytes(64);
        $until = $this->clock->now()->modify('+5 minutes');

        self::assertTrue($signatures->claim($bytes, $until), 'the first time');
        self::assertFalse($signatures->claim($bytes, $until), 'a copy');
        self::assertTrue($signatures->claim(random_bytes(64), $until), 'another signature');

        $this->clock->modify('+6 minutes');
        self::assertTrue($signatures->claim($bytes, $this->clock->now()->modify('+5 minutes')), 'forgotten once it would have expired: it is refused as stale by then');
    }

    public function testASignatureIsNotTakenInsideATransaction(): void
    {
        $signatures = $this->signatures();
        $bytes = random_bytes(64);
        $until = $this->clock->now()->modify('+5 minutes');

        try {
            $this->inTransaction(static fn(): bool => $signatures->claim($bytes, $until));
            self::fail('A claim inside a transaction would go with its rollback.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('A claim is kept whatever becomes of the work it guards', $e->getMessage());
        }
        self::assertTrue($signatures->claim($bytes, $until), 'nothing was taken');
    }
}
