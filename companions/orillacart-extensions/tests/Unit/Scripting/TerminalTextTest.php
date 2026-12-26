<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Infrastructure\WordPress\TerminalText;
use PHPUnit\Framework\TestCase;

final class TerminalTextTest extends TestCase
{
    public function testATerminalGetsWordsAndNoCommands(): void
    {
        self::assertSame("main.ocs:\n\tЗдравей, “café” 3 €", TerminalText::of("main.ocs:\n\tЗдравей, “café” 3 €"));
        self::assertSame(' ]0;owned  [2J up', TerminalText::of("\x1b]0;owned\x07\x1b[2J\rup"));
        self::assertSame(' 2J a b', TerminalText::of("\u{9b}2J\u{202e}a\u{200b}b"), 'the one-byte form of an escape, and marks nobody sees');
        self::assertStringNotContainsString("\x1b", TerminalText::of("\xff\x1b[1m"));
    }
}
