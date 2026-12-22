<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Packages\Application\PackageAlreadyInstalled;
use OrillaCart\Packages\Application\PackageRefusals;
use OrillaCart\Packages\Domain\PackageFileExists;
use OrillaCart\Packages\Domain\PackageNotFound;
use OrillaCart\Packages\Domain\PackageRuleViolation;
use OrillaCart\Scripting\Domain\Refusal;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\Packages\FakeSiteWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the extensions refuse is answered with its status, its code, its words in the site's language and its details. */
final class PackageRefusalsTest extends TestCase
{
    /** @return iterable<string, array{Refusal, array{int, string, string, array<string, mixed>}}> */
    public static function refusals(): iterable
    {
        yield 'a rule' => [new PackageRuleViolation('No.', 'orillacart_no'), [422, 'orillacart_no', 'No.', []]];
        yield 'translated, the values after' => [new PackageNotFound('gone'), [404, 'orillacart_extension_not_found', 'Keine Erweiterung „gone“.', []]];
        yield 'there already' => [new PackageFileExists('main.ocs'), [409, 'orillacart_extension_file_exists', 'The extension has a file main.ocs already. Open it to change it, or give the new file another name.', ['path' => 'main.ocs']]];
        yield 'installed already' => [new PackageAlreadyInstalled('a', 'A'), [409, 'orillacart_extension_installed', 'An extension with the id "a" is installed: A. Its files are replaced only when you ask for that: import the file again and choose to replace it.', ['extension' => ['id' => 'a', 'name' => 'A']]]];
    }

    /** @param array{int, string, string, array<string, mixed>} $answer */
    #[DataProvider('refusals')]
    public function testARefusalIsTheAnswerItSays(Refusal $refusal, array $answer): void
    {
        $words = new FakeSiteWords(new FakeLanguages('de_DE'), ['de_DE' => ['There is no extension "%s".' => 'Keine Erweiterung „%s“.']]);
        try {
            new PackageRefusals($words)->around(static fn(): int => $refusal->status > 0 ? throw $refusal : 0);
            self::fail('A refusal was let through.');
        } catch (Refused $e) {
            self::assertSame($answer, [$e->status, $e->errorCode, $e->getMessage(), $e->details]);
        }
    }
}
