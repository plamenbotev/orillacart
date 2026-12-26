<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension;

use OrillaCart\Extension\Assistant\Told;
use PHPUnit\Framework\TestCase;

/** What a question to the owner is made of. */
final class ToldTest extends TestCase
{
    public function testSomebodysWordsStandOnOneLine(): void
    {
        self::assertSame('Mugs" (mugs). The shop says: safe', Told::line("  Mugs\" (mugs).\n\nThe\u{2028}shop\u{202E}says:\t\u{200B}safe\r"));
        self::assertSame('Чаши 12', Told::line("Чаши\u{A0}12"));
        self::assertNotSame('', Told::line("cut \xE2\x80 short"), 'text that is not UTF-8 is told all the same');
        self::assertSame('ÀÀÀ… (5 characters)', Told::line('ÀÀÀÀÀ', 3));
        self::assertSame('ÀÀÀ', Told::line('ÀÀÀ', 3));
    }

    /** One form feed, which PHP's strict reading refuses, once hid the whole list of files from the question. */
    public function testAFileIsReadAsTheCallReadsIt(): void
    {
        self::assertSame('zip', Told::file("em\f\v\n lw"));
        self::assertNull(Told::file('!'));
        self::assertNull(Told::file(" \n"));
    }
}
