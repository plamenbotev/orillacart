<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Extension\Markup\PageText;
use PHPUnit\Framework\TestCase;

/**
 * Data printed in a script of the page is written by PageText::json(): with wp_json_encode() a label that holds
 * "<!--" and "<script" keeps the browser from seeing where the script ends, and the page's other scripts are gone.
 * That every script is given its data so is a PHPStan rule (ScriptDataRule).
 */
final class DataInScriptsTest extends TestCase
{
    public function testWhatAPageIsToldHoldsNothingAScriptElementReads(): void
    {
        $label = '<!-- <script> </script> [gallery] & "quotes"';
        $json = PageText::json([['label' => $label]]);

        self::assertDoesNotMatchRegularExpression('/[<>&]|--/', $json);
        self::assertSame([['label' => $label]], json_decode($json, true));
    }
}
