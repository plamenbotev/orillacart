<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Packages\Domain\ExtensionRecording;
use PHPUnit\Framework\TestCase;

/** What every keeper of recordings does, the site's and the tests' alike (PLAN 1314). */
abstract class RecordingsContract extends TestCase
{
    protected const string ONE = 'contract_1314_p';
    protected const string OTHER = 'contract_1314_q';

    abstract protected function recordings(): Recordings;

    abstract protected function inTransaction(\Closure $work): mixed;

    public function testARecordingIsReadAsItWasSavedByItsExtensionAlone(): void
    {
        $saved = $this->save(self::ONE, 'console: greet', ['steps' => [['line' => 1, 'vars' => ['b' => 1.0, 'a' => 'é']]]], 'Failed');
        self::assertGreaterThan(0, $saved->id());

        $read = $this->recordings()->find(self::ONE, $saved->id());

        self::assertNotNull($read);
        self::assertSame(
            [self::ONE, ExtensionRecording::CONSOLE, 'console: greet', 'error', 'Failed', ['steps' => [['line' => 1, 'vars' => ['b' => 1.0, 'a' => 'é']]]], '2026-12-22T10:00:00+00:00'],
            [$read->extension(), $read->source(), $read->what(), $read->outcome(), $read->message(), $read->data(), $read->recordedAt()->format(\DATE_ATOM)],
        );
        self::assertNull($this->recordings()->find(self::OTHER, $saved->id()));

        $this->inTransaction(fn() => $this->recordings()->delete($read));
        self::assertNull($this->recordings()->find(self::ONE, $saved->id()));
    }

    public function testEachSaveLetsTheOldestAndThoseOfADayAgoGo(): void
    {
        $this->save(self::OTHER, 'yesterday', at: '2026-12-21 09:59');
        for ($recording = 1; $recording <= Recordings::KEPT + 1; ++$recording) {
            $this->save(self::ONE, 'run ' . $recording);
        }

        self::assertSame([], $this->whats(self::OTHER));
        self::assertSame(array_map(static fn(int $run): string => 'run ' . $run, range(Recordings::KEPT + 1, 2)), $this->whats(self::ONE), 'newest first');
    }

    public function testRecordingsAreForgottenByTheirExtensionAndAnEmailInThem(): void
    {
        $this->save(self::ONE, 'data', ['steps' => [['vars' => ['to' => 'contract.1314@example.com']]]]);
        $this->save(self::ONE, 'another', ['steps' => [['vars' => ['to' => 'xcontract.1314@example.com']]]]);
        $this->save(self::OTHER, 'theirs');

        $this->inTransaction(fn() => $this->recordings()->forgetMentioning('contract.1314@example.com'));
        self::assertSame(['another'], $this->whats(self::ONE));
        $this->inTransaction(fn() => $this->recordings()->forgetExtension(self::ONE));
        self::assertSame([[], ['theirs']], [$this->whats(self::ONE), $this->whats(self::OTHER)]);
    }

    /**
     * @return list<string>
     *
     * @phpstan-impure
     */
    private function whats(string $extension): array
    {
        return array_map(static fn(ExtensionRecording $one): string => $one->what(), $this->recordings()->recent($extension));
    }

    /** @param array<string, mixed> $data */
    private function save(string $extension, string $what, array $data = [], ?string $message = null, string $at = '2026-12-22 10:00'): ExtensionRecording
    {
        $recording = new ExtensionRecording($extension, ExtensionRecording::CONSOLE, $what, 'error', $message, $data, new \DateTimeImmutable($at, new \DateTimeZone('UTC')));
        $this->inTransaction(fn() => $this->recordings()->save($recording));

        return $recording;
    }
}
