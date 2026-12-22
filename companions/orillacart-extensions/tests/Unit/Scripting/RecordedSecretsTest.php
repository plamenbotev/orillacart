<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Recorder;
use PHPUnit\Framework\TestCase;

/**
 * A recording hides every secret the run met, wherever and whenever it met it: a token read back from the cache,
 * one in an answer's body recorded before the run learned it, one in a form's answer, a secret read as a number.
 */
final class RecordedSecretsTest extends TestCase
{
    private const string TOKEN = 'tok_live_abcdefgh123';

    public function testATokenReadBackUnderItsNameIsHiddenThereAndAfter(): void
    {
        $recorder = new Recorder();
        $recorder->call('cache.get', ['access_token'], self::TOKEN, null, 1, 1);
        $recorder->line(2, 1, ['header' => 'Bearer ' . self::TOKEN]);

        $written = self::written($recorder);
        self::assertStringNotContainsString(self::TOKEN, $written);
        self::assertStringContainsString('cache.get', $written);
    }

    public function testATokenLearnedLateIsHiddenInWhatWasRecordedBeforeIt(): void
    {
        $recorder = new Recorder();
        $recorder->line(1, 1, ['said' => 'the provider gave ' . self::TOKEN]);
        $recorder->line(2, 1, ['answer' => ['json' => ['access_token' => self::TOKEN]]]);

        self::assertStringNotContainsString(self::TOKEN, self::written($recorder));
    }

    public function testATokenInAFormsAnswerIsLearnedFromItsName(): void
    {
        $recorder = new Recorder();
        $recorder->call('http.post', ['https://pay.example/oauth'], ['status' => 200, 'body' => 'access_token=' . self::TOKEN . '&expires_in=3600'], null, 1, 1);
        $recorder->line(2, 1, ['kept' => self::TOKEN]);

        $written = self::written($recorder);
        self::assertStringNotContainsString(self::TOKEN, $written);
        self::assertStringContainsString('pay.example', $written, 'the rest of the call is kept');
    }

    public function testASecretReadAsANumberIsHiddenAndOtherNumbersAreNot(): void
    {
        $recorder = new Recorder(['48213']);
        $recorder->line(1, 1, ['pin' => 48213, 'qty' => 2, 'price' => 48213.0]);

        $vars = $recorder->events()[0]['vars'];
        self::assertSame(['pin' => Recorder::REDACTED, 'qty' => 2, 'price' => Recorder::REDACTED], $vars);
    }

    /** The grant and the recorder of a run share what it learned: a log line hides what the recording learned. */
    public function testTheRunsGrantHidesWhatItsRecorderLearned(): void
    {
        $grant = new Grant('pay', secrets: ['sk_live_000000'], secretKeys: ['access_key']);
        $recorder = new Recorder($grant->secrets);
        $recorder->call('cache.get', ['token'], self::TOKEN, null, 1, 1);
        $grant->secrets->learn('fresh-access-0042');

        self::assertSame('got ••• and ••• and •••', $grant->hidden('got ' . self::TOKEN . ' and sk_live_000000 and fresh-access-0042'));
        self::assertTrue($grant->namesASecret('access_key'));
        self::assertFalse($grant->namesASecret('region'));
    }

    private static function written(Recorder $recorder): string
    {
        return (string) json_encode($recorder->events());
    }
}
