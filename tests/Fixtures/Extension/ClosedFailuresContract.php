<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Shared\Extension\ClosedFailures;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What every keeper of the failures of add-ons the shop cannot do without does, the site's option and the tests'
 * alike (PLAN 1160): the latest failure of each part, newest first, on the shop's clock; the same failure again
 * within a minute is kept once, as a broken rule fails on every cart a shopper opens.
 */
abstract class ClosedFailuresContract extends TestCase
{
    /** Ids no add-on gives, so a test on a site with failures of its own sees only its own. */
    protected const string PREFIX = 'contract_1160:';

    protected MockClock $clock;

    abstract protected function failures(): ClosedFailures;

    public function testTheLatestFailureOfEachPartIsListedNewestFirst(): void
    {
        $failures = $this->failures();
        $start = $this->clock->now();
        $failures->failed(self::PREFIX . 'rule', 'The rule failed (down).');
        $this->clock->modify('+2 minutes');
        $failures->failed(self::PREFIX . 'check', 'The check failed (timeout).');
        $this->clock->modify('+2 minutes');
        $failures->failed(self::PREFIX . 'rule', 'The rule failed (500).');

        self::assertSame([
            [self::PREFIX . 'rule', 'The rule failed (500).', $start->getTimestamp() + 240],
            [self::PREFIX . 'check', 'The check failed (timeout).', $start->getTimestamp() + 120],
        ], $this->own($failures->since($start->modify('-1 hour'))), 'one each, the latest, newest first, at the clock\'s time');
        self::assertSame([self::PREFIX . 'rule'], array_column($this->own($failures->since($start->modify('+3 minutes'))), 0), 'only those since the moment asked');
    }

    public function testTheSameFailureWithinAMinuteIsKeptOnce(): void
    {
        $failures = $this->failures();
        $start = $this->clock->now();
        $long = str_repeat('The register did not answer. ', 30);
        $failures->failed(self::PREFIX . 'rule', 'The rule failed.');
        $failures->failed(self::PREFIX . 'long', $long);
        $this->clock->modify('+30 seconds');
        $failures->failed(self::PREFIX . 'rule', 'The rule failed.');
        $failures->failed(self::PREFIX . 'long', $long);

        $listed = $this->own($failures->since($start->modify('-1 hour')));
        self::assertSame([$start->getTimestamp(), $start->getTimestamp()], array_column($listed, 2), 'still the first time, a long message as well');
        self::assertSame(mb_substr($long, 0, 500), $listed[array_search(self::PREFIX . 'long', array_column($listed, 0), true)][1] ?? null, 'what failed is cut to 500 characters');

        $this->clock->modify('+31 seconds');
        $failures->failed(self::PREFIX . 'rule', 'The rule failed.');
        self::assertSame($start->getTimestamp() + 61, $this->own($failures->since($start->modify('-1 hour')))[0][2] ?? null, 'a minute later it is kept again');
    }

    /**
     * @param list<array{id: string, what: string, at: \DateTimeImmutable}> $failures
     *
     * @return list<array{string, string, int}> the test's own, as id, what and when
     */
    private function own(array $failures): array
    {
        $own = [];
        foreach ($failures as $failure) {
            if (str_starts_with($failure['id'], self::PREFIX)) {
                $own[] = [$failure['id'], $failure['what'], $failure['at']->getTimestamp()];
            }
        }

        return $own;
    }
}
