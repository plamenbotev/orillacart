<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Setup;

use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Setup\Application\LegalTexts;
use PHPUnit\Framework\TestCase;

final class LegalTextsTest extends TestCase
{
    /** Directive 2011/83/EU, Article 6(1)(h) and Annex I: consumers are told of the withdrawal function and where it is. */
    public function testTheRightOfWithdrawalSaysWhereToWithdrawOnline(): void
    {
        $text = new LegalTexts(new GettextTranslations())->withdrawal(['name' => 'Acme', 'address' => '1 Main St', 'email' => 'shop@example.com', 'phone' => ''], 14);

        self::assertStringContainsString('exercise your right of withdrawal online', $text);
        self::assertStringContainsString('Withdraw from contract here', $text, 'the words of the link on every page');
        self::assertStringContainsString('the date and time of its submission', $text);
    }

    /** Article 9(2)(c) and Article 16(m): a download's period runs from the contract, and the right can end before it. */
    public function testTheRightOfWithdrawalSaysHowItIsForDownloads(): void
    {
        $text = new LegalTexts(new GettextTranslations())->withdrawal(['name' => 'Acme', 'address' => '1 Main St', 'email' => 'shop@example.com', 'phone' => ''], 14);

        self::assertStringContainsString('For a download, the withdrawal period will expire after 14 days from the day of the conclusion of the contract.', $text);
        self::assertStringContainsString('You lose the right of withdrawal from a download', $text);
    }
}
