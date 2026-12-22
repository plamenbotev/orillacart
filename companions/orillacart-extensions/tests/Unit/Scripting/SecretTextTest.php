<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\SecretText;
use PHPUnit\Framework\TestCase;

/** PLAN 1012: a secret is found however a script wrote it, so a log line, an error or a recording never shows it. */
final class SecretTextTest extends TestCase
{
    private const string SECRET = 'sk_live_4eC39HqLyjWDarjtT1';

    public function testASecretIsHiddenWrittenOutOrEncoded(): void
    {
        $written = [
            'as typed' => 'key ' . self::SECRET,
            'in an address' => 'https://api.example/?key=' . rawurlencode(self::SECRET . '/+'),
            'a Basic sign-in' => 'Authorization: Basic ' . base64_encode('shop:' . self::SECRET),
            'base64 for addresses' => 'token=' . rtrim(strtr(base64_encode(self::SECRET . '!'), '+/', '-_'), '='),
            'hex' => 'sig ' . bin2hex('x' . self::SECRET),
        ];
        foreach ($written as $how => $text) {
            $hidden = SecretText::hidden($text, [self::SECRET, self::SECRET . '/+', self::SECRET . '!']);
            self::assertStringContainsString(SecretText::DOTS, $hidden, $how);
            self::assertFalse(SecretText::holds($hidden, [self::SECRET]), "{$how}: {$hidden}");
        }
    }

    public function testTextWithoutTheSecretIsLeftAsItIs(): void
    {
        $text = 'Order 1042 sent to ' . base64_encode('nothing secret here') . ' at 12:00';

        self::assertSame($text, SecretText::hidden($text, [self::SECRET]));
        self::assertSame($text, SecretText::hidden($text, []));
    }
}
