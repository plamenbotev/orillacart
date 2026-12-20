<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Checkout\Application\ConfirmedEmails;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What every keeper of the emails guests confirmed does, the site's and the tests' alike (PLAN 1160): a key is kept
 * until when it was given, by the shop's clock, the later given in place of the earlier; a key never kept, or kept
 * until a moment that has come, is not.
 */
abstract class ConfirmedEmailsContract extends TestCase
{
    /** The keys of the test's own. */
    protected const string KEY = 'contract1160';

    /** The shop's clock: now. */
    protected MockClock $clock;

    abstract protected function emails(): ConfirmedEmails;

    protected function setUp(): void
    {
        $this->clock = new MockClock();
    }

    public function testAKeyIsKeptUntilWhenItWasGiven(): void
    {
        $emails = $this->emails();
        $now = $this->clock->now()->getTimestamp();
        [$one, $other] = [self::key(), self::key()];
        self::assertNull($emails->until($one), 'never kept');

        $emails->keep($one, $now + 3600);
        self::assertSame($now + 3600, $emails->until($one));
        self::assertNull($emails->until($other), 'each key on its own');

        $emails->keep($one, $now + 7200);
        self::assertSame($now + 7200, $emails->until($one), 'the later in place of the earlier');
    }

    public function testAKeyKeptUntilAMomentThatHasComeIsNot(): void
    {
        $emails = $this->emails();
        $now = $this->clock->now()->getTimestamp();
        [$past, $present] = [self::key(), self::key()];

        $emails->keep($past, $now - 60);
        $emails->keep($present, $now);
        self::assertSame([null, null], [$emails->until($past), $emails->until($present)]);
    }

    private static function key(): string
    {
        return self::KEY . bin2hex(random_bytes(16));
    }
}
