<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use PHPUnit\Framework\TestCase;

/** What every log of the extensions' runs does, the site's and the tests' alike (PLAN 1314). */
abstract class RunLogContract extends TestCase
{
    protected const string ONE = 'contract_1314_r';
    protected const string OTHER = 'contract_1314_s';

    abstract protected function runs(): RunLog;

    abstract protected function inTransaction(\Closure $work): mixed;

    public function testRunsAreReadNewestFirstAsTheyWereRecorded(): void
    {
        $this->record(self::ONE, str_repeat('ж', 130), 'first');
        $this->record(self::ONE, 'job hourly', null, ['time' => 1.0, 'log' => [['level' => 'info', 'message' => 'Привет']]]);
        $this->record(self::OTHER, 'job hourly', 'theirs');

        $runs = $this->runs()->recent(self::ONE);

        self::assertCount(2, $runs);
        self::assertSame(['job hourly', 'ok', null, ['time' => 1.0, 'log' => [['level' => 'info', 'message' => 'Привет']]], '2026-12-22T10:00:00+00:00'], [$runs[0]->what(), $runs[0]->outcome(), $runs[0]->message(), $runs[0]->used(), $runs[0]->ranAt()->format(\DATE_ATOM)]);
        self::assertSame([str_repeat('ж', ExtensionRun::MAX_WHAT_LENGTH), 'first'], [$runs[1]->what(), $runs[1]->message()]);
        self::assertCount(1, $this->runs()->recent(self::ONE, 1));
    }

    /** A visitor calls a public route as often as they like, and may send what a browser reports. */
    public function testWhatVisitorsCauseHidesNoFailure(): void
    {
        $this->record(self::ONE, 'on order', 'It broke', outcome: ExtensionRun::ERROR);
        $this->record(self::ONE, 'job hourly');
        for ($run = 0; $run < 12; ++$run) {
            $this->record(self::ONE, 'route GET /list');
            $this->record(self::ONE, 'route POST /code', 'No', outcome: ExtensionRun::REFUSED);
            $this->record(self::ONE, 'script a.js:1', 'Any words', outcome: ExtensionRun::BROWSER);
        }

        $runs = $this->runs()->recent(self::ONE, 12);
        self::assertCount(12, $runs);
        self::assertSame('It broke', $runs[11]->message(), 'the oldest, in its place');
        self::assertSame(['browser', 'refused', 'ok'], array_map(static fn(ExtensionRun $run): string => $run->outcome(), \array_slice($runs, 0, 3)), 'newest first');
    }

    public function testRunsAreForgottenByTheirDayAndTheirExtension(): void
    {
        $this->record(self::ONE, 'old', at: '2020-01-01 10:00');
        $this->record(self::ONE, 'new');
        $this->record(self::OTHER, 'theirs');

        $this->inTransaction(fn() => $this->runs()->forgetBefore(new \DateTimeImmutable('2020-01-02', new \DateTimeZone('UTC'))));
        self::assertSame(['new'], $this->whats(self::ONE));
        $this->inTransaction(fn() => $this->runs()->forgetExtension(self::ONE));
        self::assertSame([[], ['theirs']], [$this->whats(self::ONE), $this->whats(self::OTHER)]);
    }

    public function testTheWordsOfEveryRunGoAndThatItRanStays(): void
    {
        $this->record(self::ONE, 'said', 'No mail to contract.1314@example.com today', ['steps' => 12, 'log' => [['level' => 'info', 'message' => 'contract.1314@example.com']]]);
        $this->record(self::ONE, 'quiet', null, ['steps' => 3]);
        $this->record(self::OTHER, 'theirs', 'Hello');

        $this->inTransaction(fn() => $this->runs()->forgetWords());

        self::assertSame([['quiet', null, ['steps' => 3]], ['said', null, ['steps' => 12]]], array_map(static fn(ExtensionRun $run): array => [$run->what(), $run->message(), $run->used()], $this->runs()->recent(self::ONE)));
        self::assertNull($this->runs()->recent(self::OTHER)[0]->message(), 'every extension\'s');
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function whats(string $extension): array
    {
        return array_map(static fn(ExtensionRun $run): string => $run->what(), $this->runs()->recent($extension));
    }

    /** @param array<string, mixed> $used */
    private function record(string $extension, string $what, ?string $message = null, array $used = [], string $at = '2026-12-22 10:00', string $outcome = ExtensionRun::OK): void
    {
        $this->inTransaction(fn() => $this->runs()->record($extension, $what, $outcome, $message, $used, new \DateTimeImmutable($at, new \DateTimeZone('UTC'))));
    }
}
